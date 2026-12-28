import hashlib
import hmac
import io
import json
import os
import re
import secrets
import sqlite3
import sys
import tempfile
import time
import unicodedata
import warnings
import zipfile
from collections import Counter
from contextlib import closing, contextmanager
from datetime import date, datetime, timedelta, timezone
from itertools import groupby
from pathlib import Path
from urllib.parse import urlsplit

from flask import (
    Blueprint, Flask, abort, flash, g, jsonify, redirect, render_template, request,
    send_file, session, url_for,
)
from PIL import Image, ImageOps, UnidentifiedImageError
from werkzeug.middleware.proxy_fix import ProxyFix
from werkzeug.security import check_password_hash, generate_password_hash


ROOT = Path(__file__).resolve().parent
DATABASE = Path(os.environ.get('PROJECTS_DATABASE', '/data/projects.sqlite3'))
DOCUMENTS = DATABASE.parent / 'documents'
SECRET = os.environ['PROJECTS_SECRET_KEY']
DELETE_PASSWORD_HASH = os.environ["PROJECTS_DELETE_PASSWORD_HASH"]
DELETABLE_RECORDS = {'task': ('tasks', '任务'), 'result': ('key_results', '分目标'), 'objective': ('objectives', '总目标')}
SHANGHAI = timezone(timedelta(hours=8))
STATUS = {'todo': '待做', 'doing': '进行中', 'review': '待确认', 'done': '已交付'}
RESULT_STATUS = {'todo': '未开始', 'doing': '进行中', 'review': '待确认', 'done': '已达标'}
IMAGE_KINDS = {'reference': '参考图', 'delivery': '交付图'}
IMAGE_FORMATS = {'JPEG', 'PNG', 'WEBP', 'GIF'}
IMAGE_ERRORS = (UnidentifiedImageError, OSError, ValueError, SyntaxError, Image.DecompressionBombError, Image.DecompressionBombWarning)
MAX_IMAGE_SIZE = 10 * 1024 * 1024
MAX_DOCUMENT_SIZE = 20 * 1024 * 1024
DOCUMENT_TYPES = {'.pdf', '.doc', '.docx', '.xls', '.xlsx', '.ppt', '.pptx', '.md'}
ATTACHMENT_IMAGES = {'.jpg': 'JPEG', '.jpeg': 'JPEG', '.png': 'PNG', '.webp': 'WEBP', '.gif': 'GIF'}
INLINE_IMAGE_TYPES = {'.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.png': 'image/png', '.webp': 'image/webp', '.gif': 'image/gif'}
DEFAULT_DOCUMENT_CATEGORIES = ('运营资料', '产品资料', '数据分析', '内容素材', '任务与复盘')
SHARED_BODY_LIMIT = 20_000
SHARED_IMAGE_LIMIT = 100
Image.MAX_IMAGE_PIXELS = 30_000_000

app = Flask(__name__, static_url_path='/projects/assets')
app.config.update(
    SECRET_KEY=SECRET,
    SESSION_COOKIE_NAME='__Secure-yuhua-projects' if not os.environ.get('PROJECTS_LOCAL') else 'yuhua-projects-dev',
    SESSION_COOKIE_PATH='/projects/',
    SESSION_COOKIE_SECURE=not bool(os.environ.get('PROJECTS_LOCAL')),
    SESSION_COOKIE_HTTPONLY=True,
    SESSION_COOKIE_SAMESITE='Lax',
    SESSION_REFRESH_EACH_REQUEST=False,
    PERMANENT_SESSION_LIFETIME=timedelta(days=2),
    MAX_CONTENT_LENGTH=21 * 1024 * 1024,
    MAX_FORM_MEMORY_SIZE=128 * 1024,
    MAX_FORM_PARTS=40,
)
app.wsgi_app = ProxyFix(app.wsgi_app, x_for=1, x_proto=1)
pages = Blueprint('pages', __name__, url_prefix='/projects')
PUBLIC_ENDPOINTS = {'pages.login', 'pages.register'}
PRIVATE_FILE_ENDPOINTS = {'pages.image', 'pages.result_image', 'pages.download_document', 'pages.download_shared_file',
                          'pages.show_inline_image', 'static'}


def connect(path=DATABASE):
    con = sqlite3.connect(path, timeout=8)
    con.row_factory = sqlite3.Row
    con.execute('PRAGMA foreign_keys = ON')
    return con


def db():
    if 'db' not in g:
        g.db = connect()
    return g.db


@app.teardown_appcontext
def close_db(_error):
    con = g.pop('db', None)
    if con is not None:
        con.close()


def session_key(password_hash):
    return hmac.new(SECRET.encode(), password_hash.encode(), hashlib.sha256).hexdigest()


def name_key(name):
    return unicodedata.normalize('NFKC', name).casefold().strip()


def valid_name(name):
    return 1 <= len(name) <= 24 and name.isprintable() and bool(name_key(name))


def active_accounts():
    return db().execute('SELECT id, display_name FROM users WHERE active=1 ORDER BY id').fetchall()


@app.before_request
def guard_request():
    g.user = None
    endpoint = request.endpoint
    if endpoint is None or endpoint == 'pages.health':
        return
    if endpoint == 'static' and request.view_args['filename'] == 'app.css':
        return
    user_id = session.get('user_id')
    if user_id:
        user = db().execute('SELECT id, display_name, password_hash FROM users WHERE id=? AND active=1', (user_id,)).fetchone()
        if user and user['password_hash'] and session.get('key') == session_key(user['password_hash']):
            g.user = user
        else:
            session.clear()
    if not g.user and endpoint not in PUBLIC_ENDPOINTS:
        if endpoint in PRIVATE_FILE_ENDPOINTS:
            abort(404)
        return redirect(url_for('pages.login'), code=303)
    if request.method == 'POST':
        if endpoint in {'pages.new_shared_document', 'pages.edit_shared_document'}:
            request.max_form_parts = 512
        expected = session.get('csrf', '')
        actual = request.form.get('csrf', '')
        if not expected or not hmac.compare_digest(expected.encode(), actual.encode()):
            abort(400, '页面已过期，请返回并刷新后重试。')


@app.after_request
def protect_response(response):
    editor_connection = " connect-src 'self';" if request.endpoint in {'pages.new_shared_document', 'pages.edit_shared_document'} else ''
    response.headers.update({
        'Cache-Control': 'no-store, private',
        'X-Robots-Tag': 'noindex, nofollow',
        'X-Content-Type-Options': 'nosniff',
        'Referrer-Policy': 'no-referrer',
        'X-Frame-Options': 'DENY',
        'Content-Security-Policy': "default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self';"
                                   f"{editor_connection} base-uri 'none'; form-action 'self'; frame-ancestors 'none'",
    })
    response.vary.add('Cookie')
    return response


@app.context_processor
def shared():
    if 'csrf' not in session and (g.user or request.endpoint in PUBLIC_ENDPOINTS):
        session['csrf'] = secrets.token_urlsafe(32)
    return dict(csrf=session.get('csrf', ''), statuses=STATUS, kinds=IMAGE_KINDS, today=datetime.now(SHANGHAI).date().isoformat())


@app.template_filter('delivery_links')
def delivery_links(value):
    links = []
    for word in value.split():
        try:
            url = urlsplit(word)
        except ValueError:
            continue
        if url.scheme in {'https', 'http'} and url.hostname and not url.username and not url.password:
            if word not in links:
                links.append(word)
    return links[:8]


@app.errorhandler(400)
@app.errorhandler(403)
@app.errorhandler(404)
@app.errorhandler(409)
@app.errorhandler(413)
@app.errorhandler(429)
def error_page(err):
    messages = {
        403: '当前账号没有这项操作权限。', 404: '找不到这条记录。',
        409: '这条记录刚被更新。请重新打开，再提交你要改的内容。',
        413: '文档上限为 20 MB，图片上限为 10 MB。', 429: '尝试次数过多，请在 15 分钟后重试。',
    }
    return render_template('error.html', message=messages.get(err.code, err.description)), err.code


def limit_access_attempts():
    key = f'{request.endpoint}:{request.remote_addr or "local"}'
    now = int(time.time())
    con = db()
    with con:
        con.execute('DELETE FROM access_attempts WHERE started <= ?', (now - 900,))
        count = con.execute('''INSERT INTO access_attempts VALUES (?, ?, 1)
            ON CONFLICT(ip) DO UPDATE SET attempts=attempts+1 RETURNING attempts''', (key, now)).fetchone()[0]
    if count > 18:
        abort(429)


def start_session(user):
    with db() as con:
        key = f'{request.endpoint}:{request.remote_addr or "local"}'
        con.execute('DELETE FROM access_attempts WHERE ip=?', (key,))
    session.clear()
    session.permanent = True
    session['user_id'] = user['id']
    session['key'] = session_key(user['password_hash'])
    return redirect(url_for('pages.index'), code=303)


@pages.get('/health')
def health():
    db().execute('SELECT id FROM projects LIMIT 1').fetchone()
    db().execute('SELECT key_result_id FROM live_tasks LIMIT 1').fetchone()
    db().execute('SELECT id FROM documents LIMIT 1').fetchone()
    db().execute('SELECT id FROM shared_documents LIMIT 1').fetchone()
    db().execute('SELECT active, name_key FROM users LIMIT 1').fetchone()
    return 'ok\n'


@pages.route('/login', methods=['GET', 'POST'])
def login():
    if g.user:
        return redirect(url_for('pages.index'))
    if request.method == 'POST':
        limit_access_attempts()
        ident = name_key(request.form.get('username', ''))
        user = db().execute('''SELECT id, password_hash FROM users WHERE active=1 AND (name_key=:ident OR username=:ident)
            ORDER BY (name_key=:ident) DESC LIMIT 1''', {'ident': ident}).fetchone()
        password = request.form.get('password', '')
        if user and user['password_hash'] and len(password) <= 128 and check_password_hash(user['password_hash'], password):
            return start_session(user)
        flash('姓名或密码有误。')
    return render_template('access.html')


@pages.route('/register', methods=['GET', 'POST'])
def register():
    if g.user:
        return redirect(url_for('pages.index'))
    name = request.form.get('display_name', '').strip()
    if request.method == 'POST':
        limit_access_attempts()
        code = request.form.get('invite_code', '').strip()
        password = request.form.get('password', '')
        con = db()
        config = con.execute('SELECT invite_hash FROM registration_settings WHERE id=1').fetchone()
        if not config or not re.fullmatch(r'[0-9]{8}', code) or not check_password_hash(config['invite_hash'], code):
            flash('邀请码有误。')
        elif not valid_name(name) or not 8 <= len(password) <= 128:
            flash('请填写 1 至 24 个字符的姓名和至少 8 个字符的密码。')
        else:
            password_hash = generate_password_hash(password)
            try:
                with con:
                    user = con.execute('''INSERT INTO users (username, display_name, password_hash, name_key)
                        VALUES (?,?,?,?) RETURNING id, password_hash''',
                        (secrets.token_hex(16), name, password_hash, name_key(name))).fetchone()
            except sqlite3.IntegrityError:
                flash('这个姓名已被使用，请换一个能区分的姓名。')
            else:
                response = start_session(user)
                flash('注册成功，已登录。')
                return response
    return render_template('register.html', name=name)


@pages.post('/logout')
def logout():
    session.clear()
    return redirect(url_for('pages.login'), code=303)


@pages.route('/profile', methods=['GET', 'POST'])
def profile():
    name = g.user['display_name']
    if request.method == 'POST':
        name = request.form.get('display_name', '').strip()
        if not valid_name(name):
            flash('请输入 1 至 24 个字符的姓名。')
        else:
            try:
                with db() as con:
                    con.execute('UPDATE users SET display_name=?, name_key=? WHERE id=? AND active=1', (name, name_key(name), g.user['id']))
            except sqlite3.IntegrityError:
                flash('这个姓名已被使用，请换一个能区分的姓名。')
            else:
                flash('姓名已保存。下次可用这个姓名登录。')
                return redirect(url_for('pages.index'), code=303)
    return render_template('profile.html', name=name)


def row(sql, key):
    result = db().execute(sql, (key,)).fetchone()
    if result is None:
        abort(404)
    return result


@pages.get('/')
def index():
    return redirect(url_for('pages.board', project_id=1))


@pages.route('/new', methods=['GET', 'POST'])
def new_project():
    if request.method == 'POST':
        name = request.form.get('name', '').strip()
        if 1 <= len(name) <= 60:
            try:
                with db() as con:
                    project = con.execute('INSERT INTO projects (name) VALUES (?)', (name,))
                    con.executemany('INSERT INTO shared_categories (project_id,name,name_key) VALUES (?,?,?)',
                                    ((project.lastrowid, category, name_key(category)) for category in DEFAULT_DOCUMENT_CATEGORIES))
                return redirect(url_for('pages.board', project_id=project.lastrowid), code=303)
            except sqlite3.IntegrityError:
                flash('已有同名项目。')
        else:
            flash('请输入 1 至 60 个字符的项目名称。')
    return render_template('project.html')


@pages.get('/p/<int:project_id>')
def board(project_id):
    project = row('SELECT * FROM projects WHERE id=?', project_id)
    con = db()
    projects = con.execute('SELECT * FROM projects ORDER BY id').fetchall()
    tab = request.args.get('tab')
    if tab == 'ideas':
        content = {'ideas': con.execute('''SELECT ideas.id, ideas.body, users.display_name, tasks.id AS task_id FROM ideas
            JOIN users ON users.id=ideas.author_id LEFT JOIN live_tasks AS tasks ON tasks.id=ideas.task_id
            WHERE ideas.project_id=? ORDER BY tasks.id IS NOT NULL, ideas.id DESC''', (project_id,)).fetchall()}
    elif tab == 'okr':
        content = {'objectives': con.execute('''SELECT objectives.*, COUNT(key_results.id) AS total,
            COUNT(CASE WHEN status='done' THEN 1 END) AS met FROM live_objectives AS objectives
            LEFT JOIN live_key_results AS key_results ON key_results.objective_id=objectives.id WHERE project_id=?
            GROUP BY objectives.id ORDER BY reviewed_on IS NOT NULL, due_on, objectives.id DESC''', (project_id,)).fetchall()}
    elif tab == 'documents':
        if 'category' in request.args and 'view' not in request.args and 'owner' not in request.args:
            return redirect(url_for('pages.board', project_id=project_id, tab='knowledge', category=request.args.get('category')))
        content = project_documents(project_id)
    elif tab == 'knowledge':
        content = shared_library(project_id)
    else:
        tab = 'tasks'
        scope = request.args.get('scope', 'mine')
        conditions = {'mine': 'AND tasks.assignee_id=:viewer', 'unclaimed': "AND tasks.assignee_id IS NULL AND tasks.status!='done'",
                      'all': '', 'delivered': "AND tasks.status='done'", 'unlinked': 'AND tasks.key_result_id IS NULL'}
        if scope not in conditions:
            scope = 'mine'
        tasks = con.execute(f'''SELECT tasks.id, COALESCE(NULLIF(tasks.title,''), tasks.requirement) AS title,
            users.display_name AS assignee FROM live_tasks AS tasks LEFT JOIN users ON users.id=tasks.assignee_id
            WHERE tasks.project_id=:project {conditions[scope]}
            ORDER BY status='done', due_on, tasks.id''', {'project': project_id, 'viewer': g.user['id']}).fetchall()
        pending = con.execute('SELECT COUNT(*) FROM live_tasks WHERE project_id=? AND key_result_id IS NULL', (project_id,)).fetchone()[0]
        content = {'tasks': tasks, 'scope': scope, 'pending_links': pending}
    return render_template('board.html', project=project, projects=projects, tab=tab, **content)


@pages.post('/p/<int:project_id>/ideas')
def add_idea(project_id):
    row('SELECT id FROM projects WHERE id=?', project_id)
    body = request.form.get('body', '').strip()
    if not (1 <= len(body) <= 600):
        flash('请输入 1 至 600 个字符的想法。')
    else:
        with db() as con:
            con.execute('INSERT INTO ideas (project_id, author_id, body) VALUES (?,?,?)', (project_id, g.user['id'], body))
        flash('想法已记录。')
    return redirect(url_for('pages.board', project_id=project_id, tab='ideas'), code=303)


def valid_due_on(value):
    try:
        due = date.fromisoformat(value)
        return due.year >= 2000 and due.isoformat() == value
    except ValueError:
        return False


def task_fields():
    fields = {key: request.form.get(key, '').strip() for key in ('title', 'requirement', 'approach', 'deliverable', 'due_on')}
    limits = {'title': 160, 'requirement': 3000, 'approach': 3000, 'deliverable': 3000}
    valid = all(1 <= len(fields[key]) <= limit for key, limit in limits.items())
    return fields, valid and valid_due_on(fields['due_on'])


@pages.get('/p/<int:project_id>/tasks/new')
def legacy_new_task(project_id):
    row('SELECT id FROM projects WHERE id=?', project_id)
    return redirect(url_for('pages.board', project_id=project_id, tab='okr'))


def result_context(result_id):
    return row('''SELECT key_results.id, key_results.title, key_results.due_on, key_results.version, objectives.id AS goal_id,
        objectives.title AS goal_title, objectives.project_id, objectives.reviewed_on
        FROM live_key_results AS key_results JOIN live_objectives AS objectives ON objectives.id=key_results.objective_id
        WHERE key_results.id=?''', result_id)


def active_results(project_id):
    return db().execute('''SELECT key_results.id, key_results.title, objectives.id AS goal_id, objectives.title AS goal_title
        FROM live_key_results AS key_results JOIN live_objectives AS objectives ON objectives.id=key_results.objective_id
        WHERE objectives.project_id=? AND objectives.reviewed_on IS NULL ORDER BY objectives.id DESC, key_results.id''',
        (project_id,)).fetchall()


@pages.get('/p/<int:project_id>/ideas/<int:idea_id>/convert')
def idea_task_choice(project_id, idea_id):
    project = row('SELECT * FROM projects WHERE id=?', project_id)
    idea = idea_for_conversion(idea_id)
    if idea['project_id'] != project_id or idea['task_id']:
        abort(404)
    return render_template('idea-task-choice.html', project=project, idea=idea, results=active_results(project_id))


def idea_for_conversion(idea_id):
    return row('''SELECT ideas.id, ideas.project_id, ideas.body, tasks.id AS task_id FROM ideas
        LEFT JOIN live_tasks AS tasks ON tasks.id=ideas.task_id WHERE ideas.id=?''', idea_id)


@pages.route('/okr/results/<int:result_id>/tasks/new', methods=['GET', 'POST'])
def new_task(result_id):
    parent = result_context(result_id)
    if parent['reviewed_on']:
        abort(403)
    project_id = parent['project_id']
    project = row('SELECT * FROM projects WHERE id=?', project_id)
    idea_id = request.args.get('idea', type=int)
    idea = idea_for_conversion(idea_id) if idea_id else None
    if idea and (idea['project_id'] != project_id or idea['task_id']):
        abort(404)
    draft = {'title': idea['body'][:160] if idea else '', 'requirement': idea['body'] if idea else '',
             'approach': '', 'deliverable': '', 'due_on': parent['due_on']}
    if request.method == 'POST':
        draft, valid = task_fields()
        if valid:
            with db() as con:
                con.execute('BEGIN IMMEDIATE')
                if result_context(result_id)['reviewed_on']:
                    abort(409)
                task = con.execute('''INSERT INTO tasks (project_id, key_result_id, title, requirement, approach, deliverable, due_on)
                    VALUES (?, ?, ?, ?, ?, ?, ?)''', (project_id, result_id, draft['title'], draft['requirement'], draft['approach'],
                                                      draft['deliverable'], draft['due_on']))
                if idea:
                    updated = con.execute('''UPDATE ideas SET task_id=? WHERE id=?
                        AND NOT EXISTS (SELECT 1 FROM live_tasks WHERE live_tasks.id=ideas.task_id)''', (task.lastrowid, idea_id))
                    if not updated.rowcount:
                        abort(409)
            flash('任务已创建。')
            return redirect(url_for('pages.board', project_id=project_id, scope='unclaimed'), code=303)
        flash('请填写标题、需求、落地方式、交付标准和有效截止日期。')
    return render_template('task.html', project=project, task=None, parent=parent, draft=draft)


def task_list_after_save(project_id, assignee_id, status):
    if status == 'done':
        return redirect(url_for('pages.board', project_id=project_id, scope='delivered'), code=303)
    if assignee_id == g.user['id']:
        return redirect(url_for('pages.board', project_id=project_id), code=303)
    scope = 'unclaimed' if assignee_id is None else 'all'
    return redirect(url_for('pages.board', project_id=project_id, scope=scope), code=303)


@pages.route('/tasks/<int:task_id>', methods=['GET', 'POST'])
def task(task_id):
    current = row('SELECT * FROM live_tasks WHERE id=?', task_id)
    project = row('SELECT * FROM projects WHERE id=?', current['project_id'])
    draft = dict(current)
    draft['title'] = draft['title'] or draft['requirement']
    if request.method == 'POST':
        fields, fields_valid = task_fields()
        status = request.form.get('status', '')
        action = request.form.get('delivery_action', '')
        delivery = request.form.get('delivery', '').strip()
        version = request.form.get('version', type=int)
        if version != current['version']:
            abort(409)
        if action == 'submit' and current['status'] in {'todo', 'doing'}:
            status = 'review'
        elif action == 'confirm' and current['status'] == 'review':
            status = 'done'
        elif action:
            abort(409)
        has_delivery_image = db().execute(
            "SELECT 1 FROM attachments WHERE task_id=? AND kind='delivery' LIMIT 1", (task_id,),
        ).fetchone()
        draft.update(fields, status=status, delivery=delivery)
        if status not in STATUS:
            abort(403)
        has_document = db().execute('SELECT 1 FROM documents WHERE task_id=? LIMIT 1', (task_id,)).fetchone()
        if fields_valid and len(delivery) <= 3000 and (status not in {'review', 'done'} or delivery or has_delivery_image or has_document):
            with db() as con:
                result = con.execute('''UPDATE tasks SET title=?, requirement=?, approach=?, deliverable=?, due_on=?,
                    status=?, delivery=?, version=version+1 WHERE id=? AND version=? AND deleted_at IS NULL''', (
                    draft['title'], draft['requirement'], draft['approach'], draft['deliverable'], draft['due_on'],
                    status, delivery, task_id, version,
                ))
                if not result.rowcount:
                    abort(409)
            if action == 'submit':
                flash('已提交交付，等待确认。')
            elif action == 'confirm':
                flash('已确认交付。')
            else:
                flash('任务已保存。')
            return task_list_after_save(project['id'], current['assignee_id'], status)
        flash('请核对必填项。提交验收时，请填写交付说明或上传交付附件。')
    users = active_accounts()
    attachments = db().execute('SELECT id, name, kind, author_id FROM attachments WHERE task_id=? ORDER BY id', (task_id,)).fetchall()
    documents = db().execute('''SELECT documents.id, name, size, display_name AS uploader FROM documents
        JOIN users ON users.id=documents.author_id WHERE task_id=? ORDER BY documents.id DESC''', (task_id,)).fetchall()
    comments = db().execute('''SELECT comments.body, comments.created_at, users.display_name AS author
        FROM task_comments AS comments JOIN users ON users.id=comments.author_id
        WHERE task_id=? ORDER BY comments.id''', (task_id,)).fetchall()
    parent = result_context(current['key_result_id']) if current['key_result_id'] else None
    return render_template('task.html', project=project, task=current, draft=draft, users=users,
                           parent=parent, choices=active_results(project['id']) if not parent else [],
                           attachments=attachments, documents=documents, comments=comments,
                           shared_links=shared_document_links('task', task_id))


@pages.post('/tasks/<int:task_id>/comments')
def add_task_comment(task_id):
    body = request.form.get('body', '').strip()
    with db() as con:
        con.execute('BEGIN IMMEDIATE')
        task = row('SELECT status FROM live_tasks WHERE id=?', task_id)
        if task['status'] != 'done':
            flash('任务进度设为「已交付」后即可留言。')
        elif not 1 <= len(body) <= 2000 or '\x00' in body:
            flash('请输入 1 至 2000 个字符的评论。')
        else:
            con.execute('INSERT INTO task_comments (task_id,author_id,body,created_at) VALUES (?,?,?,?)',
                        (task_id, g.user['id'], body, datetime.now(SHANGHAI).isoformat(timespec='seconds')))
            flash('评论已发布。')
            return redirect(url_for('pages.task', task_id=task_id, _anchor='comments'), code=303)
    return redirect(url_for('pages.task', task_id=task_id), code=303)


@pages.post('/tasks/<int:task_id>/claim')
def claim_task(task_id):
    row('SELECT id FROM live_tasks WHERE id=?', task_id)
    with db() as con:
        claimed = con.execute('''UPDATE tasks SET assignee_id=?, version=version+1
            WHERE id=? AND assignee_id IS NULL AND status!='done' AND deleted_at IS NULL''', (g.user['id'], task_id))
        if not claimed.rowcount:
            flash('这条任务当前不可认领。')
            return redirect(url_for('pages.task', task_id=task_id), code=303)
    flash('认领成功，已加入「我的需求」。')
    return redirect(url_for('pages.task', task_id=task_id), code=303)


@pages.post('/tasks/<int:task_id>/assignment')
def assign_task(task_id):
    value = request.form.get('assignee_id')
    assignee_id = request.form.get('assignee_id', type=int)
    if value != '' and not db().execute('SELECT 1 FROM users WHERE id=? AND active=1', (assignee_id,)).fetchone():
        abort(400, '请选择负责人。')
    with db() as con:
        changed = con.execute('''UPDATE tasks SET assignee_id=?, version=version+1
            WHERE id=? AND version=? AND status!='done' AND deleted_at IS NULL RETURNING project_id, status''',
            (assignee_id, task_id, request.form.get('version', type=int))).fetchone()
        if changed is None:
            abort(409)
    flash('负责人已更新。')
    return task_list_after_save(changed['project_id'], assignee_id, changed['status'])


@pages.post('/tasks/<int:task_id>/link')
def link_task(task_id):
    with db() as con:
        con.execute('BEGIN IMMEDIATE')
        task = row('SELECT * FROM live_tasks WHERE id=?', task_id)
        parent = result_context(request.form.get('result_id', type=int))
        if parent['project_id'] != task['project_id'] or parent['reviewed_on']:
            abort(403)
        if task['key_result_id'] or task['version'] != request.form.get('version', type=int):
            abort(409)
        con.execute('UPDATE tasks SET key_result_id=?, version=version+1 WHERE id=?', (parent['id'], task_id))
    flash('已归入分目标。')
    return task_list_after_save(task['project_id'], task['assignee_id'], task['status'])


def encode_image(upload):
    raw = upload.stream.read(MAX_IMAGE_SIZE + 1)
    if len(raw) > MAX_IMAGE_SIZE:
        abort(413)
    out = io.BytesIO()
    with warnings.catch_warnings():
        warnings.simplefilter('error', Image.DecompressionBombWarning)
        with Image.open(io.BytesIO(raw)) as image:
            if image.format not in IMAGE_FORMATS:
                raise ValueError('Unsupported format')
            image = ImageOps.exif_transpose(image)
            image.thumbnail((2400, 2400), Image.Resampling.LANCZOS)
            image = image.convert('RGBA' if 'A' in image.getbands() or 'transparency' in image.info else 'RGB')
            image.info.clear()
            image.save(out, 'WEBP', quality=90, method=4)
    return out.getvalue()


def selected_images():
    return [upload for upload in request.files.getlist('image') if upload.filename]


def encode_batch(uploads):
    for upload in uploads:
        name = Path(upload.filename.replace(chr(92), '/')).name.strip()[:200] or '图片'
        yield name, encode_image(upload)


@pages.post('/tasks/<int:task_id>/images')
def upload_image(task_id):
    row('SELECT id FROM live_tasks WHERE id=?', task_id)
    uploads = selected_images()
    kind = request.form.get('kind')
    if not uploads or kind not in IMAGE_KINDS:
        flash('请选择图片和用途。')
        return redirect(url_for('pages.task', task_id=task_id, _anchor='images'), code=303)
    try:
        with db() as con:
            con.execute('BEGIN IMMEDIATE')
            row('SELECT id FROM live_tasks WHERE id=?', task_id)
            count = con.execute('SELECT COUNT(*) FROM attachments WHERE task_id=?', (task_id,)).fetchone()[0]
            if count + len(uploads) > 24:
                flash(f'每条任务最多 24 张图片，还可上传 {max(0, 24-count)} 张。')
            else:
                for name, content in encode_batch(uploads):
                    con.execute('INSERT INTO attachments (task_id, author_id, kind, name, mime_type, content) VALUES (?,?,?,?,?,?)',
                                (task_id, g.user['id'], kind, name, 'image/webp', content))
                flash(f'已上传 {len(uploads)} 张图片。')
    except IMAGE_ERRORS:
        flash('本批图片未保存，请检查是否均为可读取的 JPG、PNG、WebP 或 GIF。')
    return redirect(url_for('pages.task', task_id=task_id, _anchor='images'), code=303)


@pages.get('/images/<int:image_id>')
def image(image_id):
    record = row('''SELECT attachments.content, attachments.mime_type FROM attachments
        JOIN live_tasks ON live_tasks.id=attachments.task_id WHERE attachments.id=?''', image_id)
    return send_file(io.BytesIO(record['content']), mimetype=record['mime_type'], download_name='project-image.webp')


def project_documents(project_id):
    con = db()
    owners = active_accounts()
    owner_filter = request.args.get('owner', '')
    if owner_filter not in {'', 'unclaimed', *(str(owner['id']) for owner in owners)}:
        owner_filter = ''
    records = con.execute('''SELECT documents.id, documents.name, documents.size, uploader.display_name AS uploader,
        assignee.display_name AS assignee, tasks.id AS task_id, COALESCE(NULLIF(tasks.title,''), tasks.requirement) AS task_title,
        key_results.id AS result_id, key_results.title AS result_title, objectives.id AS goal_id, objectives.title AS goal_title
        FROM documents JOIN live_tasks AS tasks ON tasks.id=documents.task_id JOIN users AS uploader ON uploader.id=documents.author_id
        LEFT JOIN users AS assignee ON assignee.id=tasks.assignee_id LEFT JOIN live_key_results AS key_results ON key_results.id=tasks.key_result_id
        LEFT JOIN live_objectives AS objectives ON objectives.id=key_results.objective_id
        WHERE tasks.project_id=:project AND (:owner='' OR assignee.id=CAST(:owner AS INTEGER)
            OR (:owner='unclaimed' AND assignee.id IS NULL))
        ORDER BY objectives.id IS NULL, objectives.id, key_results.id, tasks.id, documents.id DESC''',
        {'project': project_id, 'owner': owner_filter}).fetchall()
    groups = []
    for (goal_id, goal_title), by_goal in groupby(records, lambda record: (record['goal_id'], record['goal_title'])):
        results = []
        for (result_id, result_title), by_result in groupby(by_goal, lambda record: (record['result_id'], record['result_title'])):
            tasks = [(task_id, title, list(files)) for (task_id, title), files in groupby(
                by_result, lambda record: (record['task_id'], record['task_title']))]
            results.append((result_id, result_title, tasks))
        groups.append((goal_id, goal_title, results))
    return {'document_groups': groups, 'owners': owners, 'owner_filter': owner_filter}


def document_path(key):
    if not re.fullmatch('[0-9a-f]{32}', key):
        raise ValueError('Invalid document storage key.')
    return DOCUMENTS / key


def valid_document(path, extension):
    with path.open('rb') as file:
        header = file.read(8)
    if extension == '.md':
        encoding = 'utf-16' if header.startswith((b'\xff\xfe', b'\xfe\xff')) else 'utf-8-sig'
        try:
            with path.open(encoding=encoding) as file:
                return all('\x00' not in chunk for chunk in iter(lambda: file.read(65536), ''))
        except UnicodeError:
            return False
    if extension == '.pdf':
        return header.startswith(b'%PDF-')
    if extension in {'.doc', '.xls', '.ppt'}:
        return header == bytes.fromhex('d0cf11e0a1b11ae1')
    document_parts = {'.docx': 'word/document.xml', '.xlsx': 'xl/workbook.xml', '.pptx': 'ppt/presentation.xml'}
    try:
        with zipfile.ZipFile(path) as file:
            return '[Content_Types].xml' in file.NameToInfo and document_parts[extension] in file.NameToInfo
    except zipfile.BadZipFile:
        return False


@contextmanager
def private_upload(upload, allow_images=False, images_only=False):
    name = Path(upload.filename.replace('\\', '/')).name.strip() if upload and upload.filename else ''
    extension = Path(name).suffix.lower()
    supported = set(ATTACHMENT_IMAGES) if images_only else DOCUMENT_TYPES
    if allow_images:
        supported = supported | set(ATTACHMENT_IMAGES)
    if not 1 <= len(name) <= 200 or extension not in supported or not name.isprintable():
        raise ValueError('请选择支持的附件格式，文件名最多 200 个字符。')
    key = secrets.token_hex(16)
    path = document_path(key)
    size = 0
    digest = hashlib.sha256()
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    try:
        with os.fdopen(fd, 'wb') as file:
            for block in iter(lambda: upload.stream.read(256 * 1024), b''):
                size += len(block)
                if size > (MAX_IMAGE_SIZE if images_only else MAX_DOCUMENT_SIZE):
                    abort(413)
                file.write(block)
                digest.update(block)
            file.flush()
            os.fsync(file.fileno())
        if extension in ATTACHMENT_IMAGES:
            try:
                with warnings.catch_warnings():
                    warnings.simplefilter('error', Image.DecompressionBombWarning)
                    with Image.open(path) as image:
                        valid = image.format == ATTACHMENT_IMAGES[extension]
                        image.verify()
            except IMAGE_ERRORS:
                valid = False
        else:
            valid = valid_document(path, extension)
        if not valid:
            raise ValueError('文件内容与附件格式不符。')
        yield name, key, size, digest.hexdigest()
    except BaseException:
        path.unlink(missing_ok=True)
        raise


@pages.post('/tasks/<int:task_id>/documents')
def upload_document(task_id):
    row('SELECT id FROM live_tasks WHERE id=?', task_id)
    next_page = url_for('pages.task', task_id=task_id, _anchor='documents')
    try:
        with private_upload(request.files.get('document')) as values, db() as con:
            con.execute('BEGIN IMMEDIATE')
            row('SELECT id FROM live_tasks WHERE id=?', task_id)
            con.execute('INSERT INTO documents (task_id, author_id, name, storage_key, size, sha256) VALUES (?,?,?,?,?,?)',
                        (task_id, g.user['id'], *values))
    except ValueError as exc:
        flash(str(exc))
    else:
        flash('文档已上传，可在项目的「文档」页找到。')
    return redirect(next_page, code=303)


@pages.get('/documents/<int:document_id>')
def download_document(document_id):
    document = row('''SELECT documents.name, documents.storage_key FROM documents
        JOIN live_tasks ON live_tasks.id=documents.task_id WHERE documents.id=?''', document_id)
    return send_private_document(document)


def send_private_document(document):
    path = document_path(document['storage_key'])
    if not path.is_file():
        abort(404)
    return send_file(path, mimetype='application/octet-stream', as_attachment=True, download_name=document['name'])


def shared_categories(project_id):
    records = db().execute('SELECT id, name, parent_id FROM shared_categories WHERE project_id=? ORDER BY id', (project_id,))
    categories = {record['id']: dict(record, children=[]) for record in records}
    roots = []
    for category in categories.values():
        parent = categories.get(category['parent_id'])
        (parent['children'] if parent else roots).append(category)
    ordered = []
    pending = [(category, []) for category in reversed(roots)]
    while pending:
        category, ancestors = pending.pop()
        category['ancestors'] = ancestors
        category['path'] = ' / '.join(item['name'] for item in [*ancestors, category])
        ordered.append(category)
        pending.extend((child, [*ancestors, category]) for child in reversed(category['children']))
    return roots, ordered


def shared_library(project_id):
    roots, categories = shared_categories(project_id)
    selected = request.args.get('category', type=int)
    current = next((category for category in categories if category['id'] == selected), None)
    selected = current['id'] if current else None
    documents = db().execute('''SELECT doc.id, doc.title, doc.category_id,
        maintainer.display_name AS maintainer, versions.edited_at
        FROM shared_documents AS doc
        JOIN users AS maintainer ON maintainer.id=doc.maintainer_id
        JOIN shared_document_versions AS versions ON versions.document_id=doc.id AND versions.version=doc.version
        WHERE doc.project_id=:project AND (:category IS NULL OR doc.category_id=:category)
        ORDER BY versions.edited_at DESC, doc.id DESC''', {'project': project_id, 'category': selected}).fetchall()
    grouped = {category['id']: [] for category in categories}
    grouped[None] = []
    for document in documents:
        grouped[document['category_id']].append(document)
    groups = [(category['id'], category['path'], grouped[category['id']]) for category in categories if grouped[category['id']]]
    if grouped[None]:
        groups.append((None, '未分类', grouped[None]))
    return {'knowledge_groups': groups, 'category_roots': roots, 'current_category': current, 'selected_category': selected,
            'open_categories': {category['id'] for category in [*current['ancestors'], current]} if current else set()}


@pages.route('/p/<int:project_id>/shared-categories/new', methods=['GET', 'POST'])
def new_shared_category(project_id):
    return shared_category_form(row('SELECT * FROM projects WHERE id=?', project_id), None)


@pages.route('/p/<int:project_id>/shared-categories/<int:category_id>/edit', methods=['GET', 'POST'])
def edit_shared_category(project_id, category_id):
    project = row('SELECT * FROM projects WHERE id=?', project_id)
    category = db().execute('SELECT * FROM shared_categories WHERE id=? AND project_id=?', (category_id, project_id)).fetchone()
    if category is None:
        abort(404)
    return shared_category_form(project, category)


def shared_category_form(project, category):
    project_id = project['id']
    category_id = category['id'] if category else None
    name = category['name'] if category else ''
    parent_id = category['parent_id'] if category else request.args.get('parent', type=int)
    _, categories = shared_categories(project_id)
    parents = [item for item in categories if item['id'] != category_id
               and all(parent['id'] != category_id for parent in item['ancestors'])]
    if request.method == 'POST':
        name = request.form.get('name', '').strip()
        raw_parent = request.form.get('parent_id', '')
        parent_id = request.form.get('parent_id', type=int)
        if not 1 <= len(name) <= 36 or not name.isprintable() or not name_key(name):
            flash('请输入 1 至 36 个可显示字符。')
        else:
            con = db()
            try:
                with con:
                    con.execute('BEGIN IMMEDIATE')
                    if raw_parent:
                        parent_path = con.execute('''WITH RECURSIVE ancestors(id,parent_id) AS (
                            SELECT id,parent_id FROM shared_categories WHERE project_id=? AND id=?
                            UNION SELECT c.id,c.parent_id FROM shared_categories AS c
                                JOIN ancestors AS a ON c.id=a.parent_id WHERE c.project_id=?
                            ) SELECT id FROM ancestors''', (project_id, parent_id, project_id)).fetchall()
                        if not parent_path or category_id in {item['id'] for item in parent_path}:
                            raise ValueError('请选择本项目中可用的上级分类。')
                    if category:
                        con.execute('UPDATE shared_categories SET name=?,name_key=?,parent_id=? WHERE id=?',
                                    (name, name_key(name), parent_id, category_id))
                        saved_id = category_id
                    else:
                        saved_id = con.execute('INSERT INTO shared_categories (project_id,name,name_key,parent_id) VALUES (?,?,?,?)',
                                               (project_id, name, name_key(name), parent_id)).lastrowid
            except ValueError as exc:
                flash(str(exc))
            except sqlite3.IntegrityError:
                flash('当前层级已有同名分类。')
            else:
                flash('分类已保存。' if category else '分类已创建。')
                return redirect(url_for('pages.board', project_id=project_id, tab='knowledge', category=saved_id), code=303)
    return render_template('shared-category.html', project=project, name=name, category=category,
                           parents=parents, parent_id=parent_id)


def shared_document_record(document_id):
    return row('''SELECT doc.*, categories.name AS category, maintainer.display_name AS maintainer,
        versions.body, versions.body_parts, versions.edited_at, editor.display_name AS editor FROM shared_documents AS doc
        LEFT JOIN shared_categories AS categories ON categories.id=doc.category_id
        JOIN users AS maintainer ON maintainer.id=doc.maintainer_id
        JOIN shared_document_versions AS versions ON versions.document_id=doc.id AND versions.version=doc.version
        JOIN users AS editor ON editor.id=versions.editor_id WHERE doc.id=?''', document_id)


def shared_document_links(kind, record_id):
    table, column = {'task': ('shared_document_tasks', 'task_id'), 'result': ('shared_document_results', 'result_id')}[kind]
    return db().execute(f'''SELECT doc.id, doc.title FROM {table} AS links JOIN shared_documents AS doc ON doc.id=links.document_id
        WHERE links.{column}=? ORDER BY doc.title''', (record_id,)).fetchall()


def shared_references(project_id):
    con = db()
    results = con.execute('''SELECT r.id, r.title, o.title AS objective FROM live_key_results AS r
        JOIN live_objectives AS o ON o.id=r.objective_id WHERE o.project_id=? ORDER BY o.id DESC, r.id''', (project_id,)).fetchall()
    tasks = con.execute('''SELECT id, COALESCE(NULLIF(title,''),requirement) AS title FROM live_tasks
        WHERE project_id=? ORDER BY id DESC''', (project_id,)).fetchall()
    return results, tasks


@app.template_filter('knowledge_body')
def knowledge_body(record):
    return json.loads(record['body_parts']) if record['body_parts'] is not None else [record['body']]


def parse_knowledge_body(raw):
    parts = json.loads(raw)
    if not isinstance(parts, list) or len(parts) > SHARED_IMAGE_LIMIT * 2 + 1:
        raise ValueError('正文格式不正确。')
    images = []
    for part in parts:
        if type(part) is int and 0 < part <= 2**63 - 1:
            images.append(part)
        elif not isinstance(part, str) or '\x00' in part:
            raise ValueError('正文格式不正确。')
    if len(images) > SHARED_IMAGE_LIMIT:
        raise ValueError(f'一份文档最多插入 {SHARED_IMAGE_LIMIT} 张图片。')
    return parts, set(images)


def save_shared_version(con, document_id, version, title, body, body_parts):
    con.execute('''INSERT INTO shared_document_versions (document_id,version,title,body,body_parts,editor_id,edited_at)
        VALUES (?,?,?,?,?,?,?)''',
        (document_id, version, title, body, body_parts, g.user['id'], datetime.now(SHANGHAI).isoformat(timespec='seconds')))


@pages.route('/p/<int:project_id>/shared-docs/new', methods=['GET', 'POST'])
def new_shared_document(project_id):
    return edit_shared_document_form(row('SELECT * FROM projects WHERE id=?', project_id), None)


@pages.route('/shared-docs/<int:document_id>/edit', methods=['GET', 'POST'])
def edit_shared_document(document_id):
    document = shared_document_record(document_id)
    return edit_shared_document_form(row('SELECT * FROM projects WHERE id=?', document['project_id']), document)


def edit_shared_document_form(project, document):
    con = db()
    project_id = project['id']
    _, categories = shared_categories(project_id)
    accounts = active_accounts()
    results, tasks = shared_references(project_id)
    draft = dict(document) if document else {'title': '', 'body': '', 'body_parts': None, 'maintainer_id': g.user['id'],
                                            'category_id': request.args.get('category', type=int), 'version': 0}
    document_id = document['id'] if document else None
    wanted_results = {link[0] for link in con.execute('SELECT result_id FROM shared_document_results WHERE document_id=?', (document_id,))}
    wanted_tasks = {link[0] for link in con.execute('SELECT task_id FROM shared_document_tasks WHERE document_id=?', (document_id,))}
    conflict = False
    if request.method == 'POST':
        draft.update(title=request.form.get('title', '').strip(), body=request.form.get('body', ''),
                     body_parts=None,
                     maintainer_id=request.form.get('maintainer_id', type=int), category_id=request.form.get('category_id', type=int),
                     version=request.form.get('version', type=int))
        raw_body_parts = request.form.get('body_parts', '')
        image_ids = set()
        valid_body = True
        if raw_body_parts:
            try:
                parts, image_ids = parse_knowledge_body(raw_body_parts)
                draft['body'] = ''.join(part for part in parts if isinstance(part, str))
                draft['body_parts'] = json.dumps(parts, ensure_ascii=False)
            except ValueError:
                valid_body = False
        elif document and any(isinstance(part, int) for part in knowledge_body(document)):
            draft['body_parts'] = document['body_parts']
            valid_body = draft['body'] == document['body']
        raw_results = request.form.getlist('result_id')
        raw_tasks = request.form.getlist('task_id')
        wanted_results = set(request.form.getlist('result_id', type=int))
        wanted_tasks = set(request.form.getlist('task_id', type=int))
        valid = (valid_body and 1 <= len(draft['title']) <= 120 and draft['title'].isprintable() and bool(name_key(draft['title']))
                 and len(draft['body']) <= SHARED_BODY_LIMIT and ('\x00' not in draft['body'])
                 and draft['maintainer_id'] in {user['id'] for user in accounts}
                 and (request.form.get('category_id') == '' or draft['category_id'] in {category['id'] for category in categories})
                 and len(wanted_results) == len(raw_results) and len(wanted_tasks) == len(raw_tasks))
        if not valid:
            flash('请核对标题、分类、维护人、关联和正文长度。')
        else:
            try:
                with con:
                    con.execute('BEGIN IMMEDIATE')
                    current = shared_document_record(document_id) if document else None
                    latest_results, latest_tasks = shared_references(project_id)
                    if image_ids:
                        marks = ','.join('?' for _ in image_ids)
                        allowed = con.execute(f'''SELECT id FROM shared_inline_images WHERE id IN ({marks}) AND project_id=?
                            AND (document_id=? OR (document_id IS NULL AND author_id=? AND expires_at>?))''',
                            (*image_ids, project_id, document_id, g.user['id'], int(time.time()))).fetchall()
                        if len(allowed) != len(image_ids):
                            raise ValueError('部分正文图片已失效，请删除失效图片后重新插入。')
                    if not wanted_results <= {result['id'] for result in latest_results} or not wanted_tasks <= {task['id'] for task in latest_tasks}:
                        flash('部分关联已不可用，请重新选择。')
                    elif current is not None and current['version'] != draft['version']:
                        document = current
                        draft['version'] = current['version']
                        conflict = True
                    else:
                        version = current['version'] + 1 if current else 1
                        fields = (draft['category_id'], draft['maintainer_id'], draft['title'], name_key(draft['title']))
                        if current:
                            con.execute('''UPDATE shared_documents SET category_id=?,maintainer_id=?,title=?,title_key=?,version=?
                                WHERE id=?''', (*fields, version, document_id))
                        else:
                            document_id = con.execute('''INSERT INTO shared_documents (project_id,category_id,maintainer_id,title,title_key)
                                VALUES (?,?,?,?,?)''', (project_id, *fields)).lastrowid
                        save_shared_version(con, document_id, version, draft['title'], draft['body'], draft['body_parts'])
                        con.executemany('UPDATE shared_inline_images SET document_id=?, expires_at=NULL WHERE id=?',
                                        ((document_id, image_id) for image_id in image_ids))
                        for table, column, view, selected in (
                            ('shared_document_results', 'result_id', 'live_key_results', wanted_results),
                            ('shared_document_tasks', 'task_id', 'live_tasks', wanted_tasks),
                        ):
                            con.execute(f'DELETE FROM {table} WHERE document_id=? AND {column} IN (SELECT id FROM {view})', (document_id,))
                            con.executemany(f'INSERT INTO {table} (document_id,{column}) VALUES (?,?)',
                                            ((document_id, item_id) for item_id in sorted(selected)))
                        flash('文档已保存。')
                        return redirect(url_for('pages.show_shared_document', document_id=document_id), code=303)
            except ValueError as exc:
                flash(str(exc))
            except sqlite3.IntegrityError:
                flash('这个项目已有同名文档，请修改标题。')
    return render_template('shared-edit.html', project=project, document=document, draft=draft, categories=categories,
                           accounts=accounts, results=results, tasks=tasks, wanted_results=wanted_results,
                           wanted_tasks=wanted_tasks, body_limit=SHARED_BODY_LIMIT, conflict=conflict), 409 if conflict else 200


@pages.get('/shared-docs/<int:document_id>')
def show_shared_document(document_id):
    doc = shared_document_record(document_id)
    con = db()
    files = con.execute('''SELECT files.id, files.name, users.display_name AS uploader FROM shared_document_files AS files
        JOIN users ON users.id=files.author_id WHERE document_id=? ORDER BY files.id DESC''', (document_id,)).fetchall()
    results = con.execute('''SELECT results.id, results.title, goals.title AS objective, goals.id AS objective_id
        FROM shared_document_results AS links JOIN live_key_results AS results ON results.id=links.result_id
        JOIN live_objectives AS goals ON goals.id=results.objective_id WHERE links.document_id=? ORDER BY goals.id, results.id''',
        (document_id,)).fetchall()
    tasks = con.execute('''SELECT t.id, COALESCE(NULLIF(t.title,''),t.requirement) AS title FROM shared_document_tasks AS links
        JOIN live_tasks AS t ON t.id=links.task_id WHERE links.document_id=? ORDER BY t.id''', (document_id,)).fetchall()
    return render_template('shared-document.html', document=doc, files=files, results=results, tasks=tasks)


@pages.get('/shared-docs/<int:document_id>/history')
def shared_document_history(document_id):
    doc = shared_document_record(document_id)
    selected = request.args.get('version', doc['version'], type=int)
    con = db()
    chosen = con.execute('''SELECT versions.*, users.display_name AS editor FROM shared_document_versions AS versions
        JOIN users ON users.id=versions.editor_id WHERE document_id=? AND version=?''', (document_id, selected)).fetchone()
    if chosen is None:
        abort(404)
    versions = con.execute('''SELECT version, edited_at, display_name AS editor FROM shared_document_versions
        JOIN users ON users.id=editor_id WHERE document_id=? ORDER BY version DESC''', (document_id,)).fetchall()
    return render_template('shared-history.html', document=doc, chosen=chosen, versions=versions)


@pages.post('/shared-docs/<int:document_id>/versions/<int:version>/restore')
def restore_shared_document(document_id, version):
    with db() as con:
        con.execute('BEGIN IMMEDIATE')
        doc = shared_document_record(document_id)
        if doc['version'] != request.form.get('head_version', type=int):
            abort(409)
        original = con.execute('SELECT body, body_parts FROM shared_document_versions WHERE document_id=? AND version=?',
                               (document_id, version)).fetchone()
        if original is None:
            abort(404)
        next_version = doc['version'] + 1
        save_shared_version(con, document_id, next_version, doc['title'], original['body'], original['body_parts'])
        con.execute('UPDATE shared_documents SET version=? WHERE id=?', (next_version, document_id))
    flash(f'已恢复第 {version} 版正文，并保存为第 {next_version} 版。')
    return redirect(url_for('pages.show_shared_document', document_id=document_id), code=303)


@pages.post('/shared-docs/<int:document_id>/files')
def upload_shared_file(document_id):
    row('SELECT id FROM shared_documents WHERE id=?', document_id)
    try:
        with private_upload(request.files.get('document'), allow_images=True) as values, db() as con:
            con.execute('''INSERT INTO shared_document_files (document_id,author_id,name,storage_key,size,sha256)
                VALUES (?,?,?,?,?,?)''', (document_id, g.user['id'], *values))
    except ValueError as exc:
        flash(str(exc))
    else:
        flash('附件已上传。')
    return redirect(url_for('pages.show_shared_document', document_id=document_id, _anchor='files'), code=303)


@pages.get('/shared-docs/files/<int:file_id>')
def download_shared_file(file_id):
    return send_private_document(row('SELECT name, storage_key FROM shared_document_files WHERE id=?', file_id))


@pages.post('/p/<int:project_id>/knowledge-images')
def upload_inline_image(project_id):
    row('SELECT id FROM projects WHERE id=?', project_id)
    now = int(time.time())
    try:
        with private_upload(request.files.get('image'), images_only=True) as values, db() as con:
            con.execute('BEGIN IMMEDIATE')
            expired = con.execute('''DELETE FROM shared_inline_images WHERE id IN (
                SELECT id FROM shared_inline_images WHERE document_id IS NULL AND expires_at<=?
                ORDER BY expires_at LIMIT 50) RETURNING storage_key''', (now,)).fetchall()
            image_id = con.execute('''INSERT INTO shared_inline_images
                (project_id,author_id,name,storage_key,size,sha256,expires_at) VALUES (?,?,?,?,?,?,?)''',
                (project_id, g.user['id'], *values, now + 7 * 86400)).lastrowid
    except ValueError as exc:
        return jsonify(error=str(exc)), 400
    for asset in expired:
        try:
            document_path(asset['storage_key']).unlink(missing_ok=True)
        except OSError:
            app.logger.exception('Could not remove an expired knowledge image.')
    return jsonify(id=image_id, url=url_for('pages.show_inline_image', image_id=image_id)), 201


@pages.get('/knowledge-images/<int:image_id>')
def show_inline_image(image_id):
    asset = db().execute('''SELECT name,storage_key FROM shared_inline_images WHERE id=?
        AND (document_id IS NOT NULL OR (author_id=? AND expires_at>?))''',
        (image_id, g.user['id'], int(time.time()))).fetchone()
    if asset is None:
        abort(404)
    path = document_path(asset['storage_key'])
    if not path.is_file():
        abort(404)
    return send_file(path, mimetype=INLINE_IMAGE_TYPES[Path(asset['name']).suffix.lower()], download_name=asset['name'])


@pages.route('/p/<int:project_id>/okr/new', methods=['GET', 'POST'])
def new_objective(project_id):
    project = row('SELECT * FROM projects WHERE id=?', project_id)
    title = request.form.get('title', '').strip()
    due_on = request.form.get('due_on', '').strip()
    if request.method == 'POST':
        if 1 <= len(title) <= 160 and valid_due_on(due_on):
            with db() as con:
                created = con.execute('INSERT INTO objectives (project_id, title, due_on) VALUES (?,?,?)',
                                      (project_id, title, due_on))
            flash('目标已创建。')
            return redirect(url_for('pages.objective', objective_id=created.lastrowid), code=303)
        flash('请填写目标和有效截止日期。')
    return render_template('objective-new.html', project=project, title=title, due_on=due_on)


@pages.route('/okr/<int:objective_id>', methods=['GET', 'POST'])
def objective(objective_id):
    goal = row('SELECT * FROM live_objectives WHERE id=?', objective_id)
    project = row('SELECT * FROM projects WHERE id=?', goal['project_id'])
    inputs = dict(goal)
    action = request.form.get('action')
    if request.method == 'POST':
        if goal['reviewed_on']:
            abort(409)
        if action == 'review':
            names = ('review_outcome', 'review_gap', 'review_next')
            inputs.update({name: request.form.get(name, '').strip() for name in names})
            valid = all(1 <= len(inputs[name]) <= 2000 for name in names)
            inputs['reviewed_on'] = datetime.now(SHANGHAI).date().isoformat()
            if not valid:
                flash('请填写实际结果、差距和原因，以及下一步。')
        else:
            inputs.update(title=request.form.get('title', '').strip(), due_on=request.form.get('due_on', '').strip())
            valid = action == 'details' and 1 <= len(inputs['title']) <= 160 and valid_due_on(inputs['due_on'])
            if not valid:
                flash('请填写目标和有效截止日期。')
        if valid:
            if request.form.get('version', type=int) != goal['version']:
                abort(409)
            columns = ('title', 'due_on', 'review_outcome', 'review_gap', 'review_next', 'reviewed_on')
            with db() as con:
                changed = con.execute('''UPDATE objectives SET title=?, due_on=?, review_outcome=?, review_gap=?,
                    review_next=?, reviewed_on=?, version=version+1 WHERE id=? AND version=? AND reviewed_on IS NULL AND deleted_at IS NULL''',
                    (*[inputs[name] for name in columns], objective_id, goal['version']))
                if not changed.rowcount:
                    abort(409)
            flash('复盘已保存，这期目标已归档。' if action == 'review' else '目标已保存。')
            return redirect(url_for('pages.board', project_id=project['id'], tab='okr'), code=303)
    results = db().execute('''SELECT key_results.*, users.display_name AS assignee, COUNT(key_result_images.id) AS images
        FROM live_key_results AS key_results JOIN users ON users.id=assignee_id LEFT JOIN key_result_images ON result_id=key_results.id
        WHERE objective_id=? GROUP BY key_results.id ORDER BY key_results.id''', (objective_id,)).fetchall()
    met = sum(result['status'] == 'done' for result in results)
    return render_template('objective.html', goal=goal, inputs=inputs, action=action, project=project, results=results,
                           met=met, result_status=RESULT_STATUS)


def result_details():
    details = {name: request.form.get(name, '').strip() for name in ('title', 'criteria', 'due_on')}
    assignee = request.form.get('assignee_id', type=int)
    details.update(assignee_id=assignee)
    valid = (1 <= len(details['title']) <= 160 and 1 <= len(details['criteria']) <= 2000
             and valid_due_on(details['due_on']) and db().execute('SELECT 1 FROM users WHERE id=? AND active=1', (assignee,)).fetchone())
    return details, valid


@pages.route('/okr/<int:objective_id>/results/new', defaults={'result_id': None}, methods=['GET', 'POST'])
@pages.route('/okr/<int:objective_id>/results/<int:result_id>', methods=['GET', 'POST'])
def key_result(objective_id, result_id):
    goal = row('SELECT * FROM live_objectives WHERE id=?', objective_id)
    result = row('SELECT * FROM live_key_results WHERE id=?', result_id) if result_id else None
    if result is not None and result['objective_id'] != objective_id:
        abort(404)
    editable = not goal['reviewed_on']
    if (not result or request.method == 'POST') and not editable:
        abort(403)
    draft = dict(result) if result else {'title': '', 'criteria': '', 'assignee_id': g.user['id'], 'due_on': goal['due_on'],
                                        'status': 'todo', 'progress': ''}
    con = db()
    images = con.execute('SELECT id, name FROM key_result_images WHERE result_id=? ORDER BY id', (result_id,)).fetchall()
    if request.method == 'POST':
        if result and request.form.get('version', type=int) != result['version']:
            abort(409)
        details, valid = result_details()
        draft.update(details, status=request.form.get('status', 'todo'), progress=request.form.get('progress', '').strip())
        status = draft['status']
        if status not in RESULT_STATUS:
            abort(403)
        # Reconfirm a previously accepted result after changing its acceptance criterion.
        if result and result['status'] == status == 'done' and draft['criteria'] != result['criteria']:
            draft['status'] = status = 'review'
        uploads = selected_images()
        if not valid or len(draft['progress']) > 3000:
            flash('请核对分目标、验收标准、负责人和日期。')
        elif len(images) + len(uploads) > 24:
            flash('每条分目标累计最多上传 24 张图片。')
        elif status in {'review', 'done'} and not (draft['progress'] or images or uploads):
            flash('请先填写实际结果或上传证据截图。')
        else:
            try:
                encoded_images = list(encode_batch(uploads))
            except IMAGE_ERRORS:
                flash('请上传可读取的 JPG、PNG、WebP 或 GIF 图片。')
            else:
                columns = ('title', 'criteria', 'assignee_id', 'due_on', 'status', 'progress')
                values = [draft[name] for name in columns]
                with con:
                    changed = con.execute('''UPDATE objectives SET version=version+1
                        WHERE id=? AND reviewed_on IS NULL AND deleted_at IS NULL''', (objective_id,))
                    if not changed.rowcount:
                        abort(409)
                    if result:
                        saved = con.execute('''UPDATE key_results SET title=?, criteria=?, assignee_id=?, due_on=?,
                            status=?, progress=?, version=version+1 WHERE id=? AND version=? AND deleted_at IS NULL''',
                            (*values, result_id, result['version']))
                        if not saved.rowcount:
                            abort(409)
                    else:
                        saved = con.execute('''INSERT INTO key_results (objective_id, title, criteria, assignee_id, due_on,
                            status, progress) VALUES (?,?,?,?,?,?,?)''', (objective_id, *values))
                        result_id = saved.lastrowid
                    for name, content in encoded_images:
                        con.execute('INSERT INTO key_result_images (result_id, name, content) VALUES (?,?,?)', (result_id, name, content))
                flash('分目标已保存。')
                return redirect(url_for('pages.objective', objective_id=objective_id, _anchor=f'result-{result_id}'), code=303)
    users = active_accounts()
    tasks = con.execute('''SELECT tasks.id, COALESCE(NULLIF(tasks.title,''), tasks.requirement) AS title,
        users.display_name AS assignee FROM live_tasks AS tasks LEFT JOIN users ON users.id=tasks.assignee_id
        WHERE key_result_id=? ORDER BY tasks.id''', (result_id,)).fetchall()
    return render_template('key-result.html', goal=goal, result=result, draft=draft, editable=editable,
                           users=users, tasks=tasks, images=images, result_status=RESULT_STATUS,
                           shared_links=shared_document_links('result', result_id) if result else [])


@pages.get('/okr/images/<int:image_id>')
def result_image(image_id):
    record = row('''SELECT key_result_images.content FROM key_result_images
        JOIN live_key_results ON live_key_results.id=key_result_images.result_id WHERE key_result_images.id=?''', image_id)
    return send_file(io.BytesIO(record['content']), mimetype='image/webp', download_name='okr-evidence.webp')


def deletion_context(kind, record_id):
    if kind == 'task':
        record = row('''SELECT id, project_id, version, COALESCE(NULLIF(title,''),requirement) AS title
            FROM live_tasks WHERE id=?''', record_id)
        return record, 0, 0
    if kind == 'result':
        record = result_context(record_id)
        tasks = db().execute('SELECT COUNT(*) FROM live_tasks WHERE key_result_id=?', (record_id,)).fetchone()[0]
        return record, 0, tasks
    record = row('SELECT id, project_id, version, title FROM live_objectives WHERE id=?', record_id)
    subgoals, tasks = db().execute('''SELECT COUNT(DISTINCT results.id), COUNT(tasks.id) FROM live_key_results AS results
        LEFT JOIN live_tasks AS tasks ON tasks.key_result_id=results.id WHERE results.objective_id=?''', (record_id,)).fetchone()
    return record, subgoals, tasks


@pages.route('/delete/<kind>/<int:record_id>', methods=['GET', 'POST'])
def delete_record(kind, record_id):
    if kind not in DELETABLE_RECORDS:
        abort(404)
    table, label = DELETABLE_RECORDS[kind]
    record, subgoals, tasks = deletion_context(kind, record_id)
    if kind == 'result':
        cancel_url = url_for('pages.key_result', objective_id=record['goal_id'], result_id=record_id)
        next_url = url_for('pages.objective', objective_id=record['goal_id'])
    elif kind == 'objective':
        cancel_url = url_for('pages.objective', objective_id=record_id)
        next_url = url_for('pages.board', project_id=record['project_id'], tab='okr')
    else:
        cancel_url = url_for('pages.task', task_id=record_id)
        next_url = url_for('pages.board', project_id=record['project_id'], scope='all')
    if request.method == 'POST':
        limit_access_attempts()
        password = request.form.get('password', '')
        if len(password) > 128 or not check_password_hash(DELETE_PASSWORD_HASH, password):
            flash('删除密码不正确。')
        else:
            confirmed = tuple(request.form.get(field, type=int) for field in ('version', 'subgoals', 'tasks'))
            mark = (datetime.now(timezone.utc).isoformat(), g.user['id'], record_id)
            with db() as con:
                con.execute('BEGIN IMMEDIATE')
                latest, latest_subgoals, latest_tasks = deletion_context(kind, record_id)
                if confirmed != (latest['version'], latest_subgoals, latest_tasks):
                    abort(409)
                if kind == 'objective':
                    con.execute('''UPDATE tasks SET deleted_at=?, deleted_by=?, version=version+1 WHERE deleted_at IS NULL
                        AND key_result_id IN (SELECT id FROM live_key_results WHERE objective_id=?)''', mark)
                    con.execute('''UPDATE key_results SET deleted_at=?, deleted_by=?, version=version+1
                        WHERE objective_id=? AND deleted_at IS NULL''', mark)
                elif kind == 'result':
                    con.execute('''UPDATE tasks SET deleted_at=?, deleted_by=?, version=version+1
                        WHERE key_result_id=? AND deleted_at IS NULL''', mark)
                    con.execute('UPDATE objectives SET version=version+1 WHERE id=?', (record['goal_id'],))
                con.execute(f'UPDATE {table} SET deleted_at=?, deleted_by=?, version=version+1 WHERE id=? AND deleted_at IS NULL', mark)
            flash(f'{label}已删除。')
            return redirect(next_url, code=303)
    return render_template('delete.html', record=record, label=label, subgoals=subgoals, tasks=tasks, cancel_url=cancel_url)


app.register_blueprint(pages)


def initialize_database():
    DOCUMENTS.mkdir(mode=0o700, exist_ok=True)
    with closing(connect()) as con:
        con.execute('PRAGMA journal_mode=WAL')
        con.executescript((ROOT / 'schema.sql').read_text(encoding='utf-8'))
        if 'active' not in {field['name'] for field in con.execute('PRAGMA table_info(users)')}:
            con.execute('PRAGMA foreign_keys=OFF')
            with con:
                con.executescript((ROOT / 'accounts.sql').read_text(encoding='utf-8'))
                names = [(name_key(user['display_name']), user['id']) for user in con.execute('SELECT id, display_name FROM users WHERE active=1')]
                counts = Counter(key for key, _ in names)
                con.executemany('UPDATE users SET name_key=? WHERE id=?', ((key, user_id) for key, user_id in names if counts[key] == 1))
                if con.execute('PRAGMA foreign_key_check').fetchone():
                    raise SystemExit('Account migration failed the foreign key check.')
            con.execute('PRAGMA foreign_keys=ON')
        if 'key_result_id' not in {field['name'] for field in con.execute('PRAGMA table_info(tasks)')}:
            con.execute('PRAGMA foreign_keys=OFF')
            with con:
                con.executescript((ROOT / 'task-hierarchy.sql').read_text(encoding='utf-8'))
                if con.execute('PRAGMA foreign_key_check').fetchone():
                    raise SystemExit('Task migration failed the foreign key check.')
            con.execute('PRAGMA foreign_keys=ON')
        if 'parent_id' not in {field['name'] for field in con.execute('PRAGMA table_info(shared_categories)')}:
            con.execute('PRAGMA foreign_keys=OFF')
            with con:
                con.execute('BEGIN IMMEDIATE')
                con.execute('''CREATE TABLE shared_categories_next (
                    id INTEGER PRIMARY KEY,
                    project_id INTEGER NOT NULL REFERENCES projects(id),
                    name TEXT NOT NULL,
                    name_key TEXT NOT NULL,
                    parent_id INTEGER REFERENCES shared_categories_next(id)
                )''')
                con.execute('''INSERT INTO shared_categories_next (id,project_id,name,name_key)
                    SELECT id,project_id,name,name_key FROM shared_categories''')
                con.execute('DROP TABLE shared_categories')
                con.execute('ALTER TABLE shared_categories_next RENAME TO shared_categories')
                if con.execute('PRAGMA foreign_key_check').fetchone():
                    raise SystemExit('Knowledge category migration failed the foreign key check.')
            con.execute('PRAGMA foreign_keys=ON')
        with con:
            con.execute('BEGIN IMMEDIATE')
            if 'body_parts' not in {field['name'] for field in con.execute('PRAGMA table_info(shared_document_versions)')}:
                con.execute('ALTER TABLE shared_document_versions ADD COLUMN body_parts TEXT')
            con.execute('''CREATE UNIQUE INDEX IF NOT EXISTS shared_category_sibling_names
                ON shared_categories(project_id, COALESCE(parent_id,0), name_key)''')
            con.execute('CREATE INDEX IF NOT EXISTS shared_category_children ON shared_categories(project_id,parent_id)')
            for table, _ in DELETABLE_RECORDS.values():
                columns = {field['name'] for field in con.execute(f'PRAGMA table_info({table})')}
                if 'deleted_at' not in columns:
                    con.execute(f'ALTER TABLE {table} ADD COLUMN deleted_at TEXT')
                    con.execute(f'ALTER TABLE {table} ADD COLUMN deleted_by INTEGER REFERENCES users(id)')
                con.execute(f'CREATE VIEW IF NOT EXISTS live_{table} AS SELECT * FROM {table} WHERE deleted_at IS NULL')
            projects_without_categories = con.execute('''SELECT id FROM projects
                WHERE NOT EXISTS (SELECT 1 FROM shared_categories WHERE project_id=projects.id)''').fetchall()
            con.executemany('INSERT INTO shared_categories (project_id,name,name_key) VALUES (?,?,?)',
                            ((project['id'], category, name_key(category))
                             for project in projects_without_categories for category in DEFAULT_DOCUMENT_CATEGORIES))


def snapshot_database(path):
    with closing(connect()) as con, closing(sqlite3.connect(path)) as snapshot:
        con.backup(snapshot)
        if snapshot.execute('PRAGMA integrity_check').fetchone()[0] != 'ok':
            raise SystemExit('Backup integrity check failed.')


def backup_bundle(target):
    with tempfile.TemporaryDirectory(dir=target.parent) as temporary:
        staging = Path(temporary)
        snapshot = staging / 'projects.sqlite3'
        archive = staging / 'backup.zip'
        snapshot_database(snapshot)
        with closing(connect(snapshot)) as con:
            with con:
                con.execute('DELETE FROM shared_inline_images WHERE document_id IS NULL')
            records = con.execute('''SELECT storage_key, size, sha256 FROM documents
                UNION ALL SELECT storage_key, size, sha256 FROM shared_document_files
                UNION ALL SELECT storage_key, size, sha256 FROM shared_inline_images''').fetchall()
        with zipfile.ZipFile(archive, 'w', compression=zipfile.ZIP_DEFLATED) as bundle:
            bundle.write(snapshot, 'projects.sqlite3')
            for record in records:
                path = document_path(record['storage_key'])
                bundle.write(path, f'documents/{path.name}')
        with zipfile.ZipFile(archive) as bundle:
            for record in records:
                member = bundle.getinfo(f"documents/{record['storage_key']}")
                with bundle.open(member) as file:
                    if member.file_size != record['size'] or hashlib.file_digest(file, 'sha256').hexdigest() != record['sha256']:
                        raise SystemExit('Document backup integrity check failed.')
        archive.replace(target)


def main():
    if sys.argv[1:] == ['init']:
        initialize_database()
    elif sys.argv[1:] == ['set-owner-password']:
        password = sys.stdin.readline(130).rstrip('\r\n')
        if not 1 <= len(password) <= 128:
            raise SystemExit('Provide a password of 1 to 128 characters on stdin.')
        password_hash = generate_password_hash(password)
        with closing(connect()) as con, con:
            result = con.execute('UPDATE users SET password_hash=? WHERE username=? AND active=1', (password_hash, 'owner'))
            if result.rowcount != 1:
                raise SystemExit('Owner account is missing.')
        print('Owner password updated.')
    elif sys.argv[1:] == ['set-invite-code']:
        code = sys.stdin.readline(10).strip()
        if not re.fullmatch(r'[0-9]{8}', code):
            raise SystemExit('Provide an eight-digit invitation code on stdin.')
        invite_hash = generate_password_hash(code)
        with closing(connect()) as con, con:
            con.execute('INSERT INTO registration_settings VALUES (1,?) ON CONFLICT(id) DO UPDATE SET invite_hash=excluded.invite_hash', (invite_hash,))
        print('Registration invitation configured.')
    elif len(sys.argv) == 3 and sys.argv[1] == 'backup':
        target = Path(sys.argv[2])
        staging = target.with_suffix('.partial')
        snapshot_database(staging)
        staging.replace(target)
    elif len(sys.argv) == 3 and sys.argv[1] == 'backup-bundle':
        backup_bundle(Path(sys.argv[2]))
    else:
        raise SystemExit('Usage: app.py init | set-owner-password | set-invite-code | backup FILE | backup-bundle ZIP')


if __name__ == '__main__':
    main()
