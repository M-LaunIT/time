"""Verify a real v1 database upgrade and the portable first-time setup helper."""
from __future__ import annotations

import os
import secrets
import socket
import sqlite3
import subprocess
import time
import urllib.request
from integration import PHP, ROOT

storage = ROOT / ".local" / ("migration-" + secrets.token_hex(4))
storage.mkdir(parents=True)
database = storage / "time.sqlite"
connection = sqlite3.connect(database)
connection.executescript("""
CREATE TABLE clients(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL COLLATE NOCASE UNIQUE,note TEXT NOT NULL DEFAULT '',archived INTEGER NOT NULL DEFAULT 0,created_at INTEGER NOT NULL,version INTEGER NOT NULL DEFAULT 1);
CREATE TABLE projects(id INTEGER PRIMARY KEY AUTOINCREMENT,client_id INTEGER NOT NULL REFERENCES clients(id),name TEXT NOT NULL COLLATE NOCASE,archived INTEGER NOT NULL DEFAULT 0,created_at INTEGER NOT NULL,version INTEGER NOT NULL DEFAULT 1,UNIQUE(client_id,name));
CREATE TABLE entries(id INTEGER PRIMARY KEY AUTOINCREMENT,client_id INTEGER NOT NULL REFERENCES clients(id),project_id INTEGER REFERENCES projects(id),description TEXT NOT NULL DEFAULT '',work_date TEXT NOT NULL,mode TEXT NOT NULL CHECK(mode IN ('range','duration','timer')),started_at INTEGER,ended_at INTEGER,duration_seconds INTEGER NOT NULL CHECK(duration_seconds>0),created_at INTEGER NOT NULL,updated_at INTEGER NOT NULL,version INTEGER NOT NULL DEFAULT 1,request_key TEXT UNIQUE);
CREATE TABLE timer(id INTEGER PRIMARY KEY CHECK(id=1),token TEXT NOT NULL,client_id INTEGER NOT NULL REFERENCES clients(id),project_id INTEGER REFERENCES projects(id),description TEXT NOT NULL DEFAULT '',started_at INTEGER NOT NULL);
INSERT INTO clients(id,name,created_at) VALUES(1,'Bestandskunde',1000);
INSERT INTO entries(client_id,description,work_date,mode,duration_seconds,created_at,updated_at) VALUES(1,'Bestandsbuchung','2026-12-17','duration',5400,1000,1000);
INSERT INTO timer(id,token,client_id,description,started_at) VALUES(1,'legacy-timer-token',1,'Laufende Bestandszeit',1000);
PRAGMA user_version=1;
""")
connection.close()
with socket.socket() as sock:
    sock.bind(("127.0.0.1", 0))
    port = sock.getsockname()[1]
options = []
if (PHP.parent / "ext/php_pdo_sqlite.dll").is_file():
    options = ["-n", "-d", f"extension_dir={PHP.parent / 'ext'}", "-d", "extension=pdo_sqlite", "-d", "extension=sqlite3"]
server = subprocess.Popen([str(PHP), *options, "-S", f"127.0.0.1:{port}", "-t", str(ROOT / "web"), str(ROOT / "tests/router.php")], env={**os.environ, "TIME_ENV": "development", "TIME_STORAGE_DIR": str(storage)}, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, "CREATE_NO_WINDOW", 0))
try:
    for _ in range(80):
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=.1):
                break
        except OSError:
            time.sleep(.1)
    for _ in range(2):
        with urllib.request.urlopen(f"http://127.0.0.1:{port}/api.php?action=bootstrap", timeout=15) as response:
            assert response.status == 200
    connection = sqlite3.connect(database)
    assert connection.execute("PRAGMA user_version").fetchone()[0] == 3
    assert connection.execute("SELECT description,duration_seconds,person_id FROM entries").fetchone() == ("Bestandsbuchung", 5400, None)
    assert connection.execute("SELECT token,started_at,person_id FROM timer").fetchone() == ("legacy-timer-token", 1000, None)
    assert connection.execute("SELECT person_id FROM timer_people").fetchone() == (None,)
    connection.close()
    backups = list((storage / "_Old").glob("*.sqlite"))
    assert len(backups) == 1
    backup = sqlite3.connect(backups[0])
    assert backup.execute("PRAGMA user_version").fetchone()[0] == 1
    assert backup.execute("SELECT duration_seconds FROM entries").fetchone()[0] == 5400
    assert "person_id" not in [row[1] for row in backup.execute("PRAGMA table_info(entries)")]
    backup.close()
    # Recreate a v2 installation with a running timer assigned to a colleague.
    connection = sqlite3.connect(database)
    connection.executescript("""
    DROP TABLE timer_people;
    DROP TABLE entry_batches;
    INSERT INTO people(id,name,kind,created_at) VALUES(1,'Bestandsperson','colleague',1000);
    UPDATE entries SET person_id=1;
    UPDATE timer SET person_id=1;
    PRAGMA user_version=2;
    """)
    connection.close()
    with urllib.request.urlopen(f"http://127.0.0.1:{port}/api.php?action=bootstrap", timeout=15) as response:
        assert response.status == 200
    connection = sqlite3.connect(database)
    assert connection.execute("PRAGMA user_version").fetchone()[0] == 3
    assert connection.execute("SELECT person_id,duration_seconds FROM entries").fetchone() == (1, 5400)
    assert connection.execute("SELECT person_id FROM timer_people").fetchone() == (1,)
    connection.close()
    assert len(list((storage / "_Old").glob("*.sqlite"))) == 2
finally:
    server.terminate()
    server.wait(timeout=10)

installation = ROOT / ".local" / ("install-" + secrets.token_hex(4))
command = [str(PHP), str(ROOT / "scripts/setup.php"), "--url=https://zeit.example.org", f"--storage={installation}"]
result = subprocess.run(command, capture_output=True, text=True)
assert result.returncode == 0, result.stderr
key = (installation / "setup.key").read_text()
assert len(key) == 64 and key not in result.stdout
assert key in (installation / "Zugang_einrichten.html").read_text(encoding="utf-8")
assert subprocess.run(command, capture_output=True).returncode == 1
assert (installation / "setup.key").read_text() == key
assert subprocess.run([str(PHP), str(ROOT / "scripts/setup.php"), "--url=https://zeit.example.org", f"--storage={ROOT / 'web'}"], capture_output=True).returncode == 1
assert not (ROOT / "web/setup.key").exists()
assert subprocess.run([str(PHP), str(ROOT / "scripts/setup.php"), "--url=http://zeit.example.org"], capture_output=True).returncode == 1
print("Migration/setup checks passed: v1/v2 bookings and running timers retain their person assignment, private backups, upgrade runs once, setup keys remain private and are never overwritten.")
