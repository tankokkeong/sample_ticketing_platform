<?php
/**
 * Database‑backed session handler for AWS Auto Scaling / multi‑server deployments.
 * Uses the `sessions` table in MySQL instead of local files, so all EC2 instances
 * behind a Load Balancer share the same session state.
 */

require_once __DIR__ . '/db.php';

class DbSessionHandler implements SessionHandlerInterface
{
    private $conn;

    public function __construct($conn)
    {
        $this->conn = $conn;
    }

    public function open($savePath, $sessionName): bool
    {
        return true; // Connection already open via db.php
    }

    public function close(): bool
    {
        return true;
    }

    public function read($sessionId): string
    {
        $stmt = $this->conn->prepare("SELECT data FROM sessions WHERE id = ?");
        $stmt->bind_param('s', $sessionId);
        $stmt->execute();
        $stmt->bind_result($data);
        $stmt->fetch();
        $stmt->close();
        return $data ?? '';
    }

    public function write($sessionId, $data): bool
    {
        $stmt = $this->conn->prepare("REPLACE INTO sessions (id, data, last_access) VALUES (?, ?, UNIX_TIMESTAMP())");
        $stmt->bind_param('ss', $sessionId, $data);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function destroy($sessionId): bool
    {
        $stmt = $this->conn->prepare("DELETE FROM sessions WHERE id = ?");
        $stmt->bind_param('s', $sessionId);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function gc($maxLifetime): int|false
    {
        $cutoff = time() - $maxLifetime;
        $stmt = $this->conn->prepare("DELETE FROM sessions WHERE last_access < ?");
        $stmt->bind_param('i', $cutoff);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $affected;
    }
}

// Register the DB session handler
$handler = new DbSessionHandler($conn);
session_set_save_handler($handler, true);