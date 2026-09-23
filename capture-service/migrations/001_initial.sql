PRAGMA journal_mode=WAL;
CREATE TABLE IF NOT EXISTS projects (
 id TEXT PRIMARY KEY, name TEXT NOT NULL, url TEXT NOT NULL,
 status TEXT NOT NULL, task TEXT NOT NULL DEFAULT 'discover',
 created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL,
 heartbeat INTEGER, lease TEXT, cancel INTEGER NOT NULL DEFAULT 0,
 payload TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS projects_queue ON projects(status, created_at);
CREATE TABLE IF NOT EXISTS schema_migrations(version INTEGER PRIMARY KEY, applied_at INTEGER NOT NULL);
INSERT OR IGNORE INTO schema_migrations VALUES(1,unixepoch());
