<?php
class AutoLogger {
    private $conn;
    private $user_id;

    public function __construct($conn, $user_id = null) {
        $this->conn = $conn;
        // If no user ID provided, treat as system-level event with user_id = 0
        $this->user_id = $user_id ?? 0;
    }

    /**
     * Log into the logs table
     */
    public function log($action_type, $module, $record_id = null, $description = null) {
        $rid = $record_id !== null ? (string)$record_id : '';
        $desc = $description !== null ? (string)$description : '';

        $sql = "INSERT INTO logs (user_id, action_type, module, record_id, description, log_time)
                VALUES (?, ?, ?, ?, ?, NOW())";
        $stmt = $this->conn->prepare($sql);

        if (!$stmt) {
            error_log("AutoLogger SQL Error: " . $this->conn->error);
            return false;
        }

        $stmt->bind_param(
            "issss",
            $this->user_id,
            $action_type,
            $module,
            $rid,
            $desc
        );

        return $stmt->execute();
    }

    /**
     * Log a general event (like Login/Logout) without touching other tables
     */
    public function logEvent($action_type, $module, $description = null) {
        return $this->log($action_type, $module, null, $description);
    }

    /**
     * Log insert/update/delete with record data snapshot
     */
    public function add($action_type, $table, $data, $record_id = null) {
        $action_type = trim($action_type);
        $description = $action_type . " on $table: " . json_encode($data);
        return $this->log($action_type, $table, $record_id, $description);
    }

    /**
     * Log update with record data snapshot
     */
    public function edit($action_type, $table, $data, $id_field, $record_id = null) {
        $action_type = trim($action_type);
        $rid = $record_id !== null ? (string)$record_id : '';
        $description = $action_type . " on $table: " . json_encode($data) . " where $id_field = $rid";
        return $this->log($action_type, $table, $rid, $description);
    }
}
?>
