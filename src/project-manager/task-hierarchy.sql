BEGIN IMMEDIATE;

CREATE TABLE tasks_next (
    id INTEGER PRIMARY KEY,
    project_id INTEGER NOT NULL REFERENCES projects(id),
    title TEXT NOT NULL DEFAULT '',
    requirement TEXT NOT NULL,
    approach TEXT NOT NULL,
    deliverable TEXT NOT NULL,
    assignee_id INTEGER REFERENCES users(id),
    due_on TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'todo' CHECK (status IN ('todo', 'doing', 'review', 'done')),
    delivery TEXT NOT NULL DEFAULT '',
    version INTEGER NOT NULL DEFAULT 1,
    key_result_id INTEGER REFERENCES key_results(id)
);

INSERT INTO tasks_next (id, project_id, title, requirement, approach, deliverable, assignee_id,
    due_on, status, delivery, version, key_result_id)
SELECT tasks.id, tasks.project_id, tasks.requirement, tasks.requirement, tasks.approach, tasks.deliverable,
    tasks.assignee_id, tasks.due_on, tasks.status, tasks.delivery, tasks.version,
    (SELECT MIN(key_results.id) FROM key_results JOIN objectives ON objectives.id=key_results.objective_id
     WHERE key_results.task_id=tasks.id AND objectives.project_id=tasks.project_id HAVING COUNT(*)=1)
FROM tasks;

DROP TABLE tasks;
ALTER TABLE tasks_next RENAME TO tasks;
CREATE INDEX tasks_project_claim ON tasks(project_id, assignee_id);
CREATE INDEX tasks_key_result ON tasks(key_result_id);
