PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY CHECK (id IN (1, 2)),
    username TEXT UNIQUE NOT NULL,
    display_name TEXT NOT NULL,
    password_hash TEXT
);

CREATE TABLE IF NOT EXISTS projects (
    id INTEGER PRIMARY KEY,
    name TEXT UNIQUE NOT NULL
);

CREATE TABLE IF NOT EXISTS tasks (
    id INTEGER PRIMARY KEY,
    project_id INTEGER NOT NULL REFERENCES projects(id),
    requirement TEXT NOT NULL,
    approach TEXT NOT NULL,
    deliverable TEXT NOT NULL,
    assignee_id INTEGER NOT NULL REFERENCES users(id),
    due_on TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'todo' CHECK (status IN ('todo', 'doing', 'review', 'done')),
    delivery TEXT NOT NULL DEFAULT '',
    version INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS ideas (
    id INTEGER PRIMARY KEY,
    project_id INTEGER NOT NULL REFERENCES projects(id),
    author_id INTEGER NOT NULL REFERENCES users(id),
    body TEXT NOT NULL,
    task_id INTEGER UNIQUE REFERENCES tasks(id)
);

CREATE TABLE IF NOT EXISTS task_comments (
    id INTEGER PRIMARY KEY,
    task_id INTEGER NOT NULL REFERENCES tasks(id),
    author_id INTEGER NOT NULL REFERENCES users(id),
    body TEXT NOT NULL,
    created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS task_comments_task ON task_comments(task_id, id);

CREATE TABLE IF NOT EXISTS attachments (
    id INTEGER PRIMARY KEY,
    task_id INTEGER NOT NULL REFERENCES tasks(id),
    author_id INTEGER NOT NULL REFERENCES users(id),
    kind TEXT NOT NULL CHECK (kind IN ('reference', 'delivery')),
    name TEXT NOT NULL,
    mime_type TEXT NOT NULL,
    content BLOB NOT NULL
);

CREATE TABLE IF NOT EXISTS objectives (
    id INTEGER PRIMARY KEY,
    project_id INTEGER NOT NULL REFERENCES projects(id),
    title TEXT NOT NULL,
    due_on TEXT NOT NULL,
    review_outcome TEXT NOT NULL DEFAULT '',
    review_gap TEXT NOT NULL DEFAULT '',
    review_next TEXT NOT NULL DEFAULT '',
    reviewed_on TEXT,
    version INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS key_results (
    id INTEGER PRIMARY KEY,
    objective_id INTEGER NOT NULL REFERENCES objectives(id),
    title TEXT NOT NULL,
    criteria TEXT NOT NULL,
    assignee_id INTEGER NOT NULL REFERENCES users(id),
    due_on TEXT NOT NULL,
    task_id INTEGER REFERENCES tasks(id),
    status TEXT NOT NULL DEFAULT 'todo' CHECK (status IN ('todo', 'doing', 'review', 'done')),
    progress TEXT NOT NULL DEFAULT '',
    version INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS key_result_images (
    id INTEGER PRIMARY KEY,
    result_id INTEGER NOT NULL REFERENCES key_results(id),
    name TEXT NOT NULL,
    content BLOB NOT NULL
);

CREATE TABLE IF NOT EXISTS documents (
    id INTEGER PRIMARY KEY,
    task_id INTEGER NOT NULL REFERENCES tasks(id),
    author_id INTEGER NOT NULL REFERENCES users(id),
    name TEXT NOT NULL,
    storage_key TEXT NOT NULL UNIQUE,
    size INTEGER NOT NULL,
    sha256 TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS shared_categories (
    id INTEGER PRIMARY KEY,
    project_id INTEGER NOT NULL REFERENCES projects(id),
    name TEXT NOT NULL,
    name_key TEXT NOT NULL,
    parent_id INTEGER REFERENCES shared_categories(id)
);

CREATE TABLE IF NOT EXISTS shared_documents (
    id INTEGER PRIMARY KEY,
    project_id INTEGER NOT NULL REFERENCES projects(id),
    category_id INTEGER REFERENCES shared_categories(id),
    maintainer_id INTEGER NOT NULL REFERENCES users(id),
    title TEXT NOT NULL,
    title_key TEXT NOT NULL,
    version INTEGER NOT NULL DEFAULT 1,
    UNIQUE(project_id, title_key)
);

CREATE TABLE IF NOT EXISTS shared_document_versions (
    document_id INTEGER NOT NULL REFERENCES shared_documents(id),
    version INTEGER NOT NULL,
    title TEXT NOT NULL,
    body TEXT NOT NULL,
    body_parts TEXT,
    editor_id INTEGER NOT NULL REFERENCES users(id),
    edited_at TEXT NOT NULL,
    PRIMARY KEY(document_id, version)
);

CREATE TABLE IF NOT EXISTS shared_document_results (
    document_id INTEGER NOT NULL REFERENCES shared_documents(id),
    result_id INTEGER NOT NULL REFERENCES key_results(id),
    PRIMARY KEY(document_id, result_id)
);

CREATE TABLE IF NOT EXISTS shared_document_tasks (
    document_id INTEGER NOT NULL REFERENCES shared_documents(id),
    task_id INTEGER NOT NULL REFERENCES tasks(id),
    PRIMARY KEY(document_id, task_id)
);

CREATE TABLE IF NOT EXISTS shared_document_files (
    id INTEGER PRIMARY KEY,
    document_id INTEGER NOT NULL REFERENCES shared_documents(id),
    author_id INTEGER NOT NULL REFERENCES users(id),
    name TEXT NOT NULL,
    storage_key TEXT NOT NULL UNIQUE,
    size INTEGER NOT NULL,
    sha256 TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS shared_inline_images (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id),
    document_id INTEGER REFERENCES shared_documents(id),
    author_id INTEGER NOT NULL REFERENCES users(id),
    name TEXT NOT NULL,
    storage_key TEXT NOT NULL UNIQUE,
    size INTEGER NOT NULL,
    sha256 TEXT NOT NULL,
    expires_at INTEGER
);

CREATE INDEX IF NOT EXISTS shared_inline_image_drafts ON shared_inline_images(expires_at) WHERE document_id IS NULL;

CREATE INDEX IF NOT EXISTS shared_files_document ON shared_document_files(document_id);
CREATE INDEX IF NOT EXISTS shared_by_result ON shared_document_results(result_id);
CREATE INDEX IF NOT EXISTS shared_by_task ON shared_document_tasks(task_id);
CREATE INDEX IF NOT EXISTS documents_task ON documents(task_id);
CREATE INDEX IF NOT EXISTS objectives_project ON objectives(project_id);
CREATE INDEX IF NOT EXISTS key_results_objective ON key_results(objective_id);
CREATE INDEX IF NOT EXISTS key_result_images_result ON key_result_images(result_id);

CREATE TABLE IF NOT EXISTS access_attempts (
    ip TEXT PRIMARY KEY,
    started INTEGER NOT NULL,
    attempts INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS registration_settings (
    id INTEGER PRIMARY KEY CHECK (id=1),
    invite_hash TEXT NOT NULL
);

INSERT OR IGNORE INTO projects (id, name) VALUES (1, 'YUHUA 独立站');
