<!-- Database -->
<?php
class Database {
    private $host = '127.0.0.1';
    private $user = 'root';
    private $password = '';
    private $dbname = 'LMS';
    public $conn;

    public function getDbName() {
        return $this->dbname;
    }

    public function __construct() {
        $this->conn = new mysqli(
            $this->host,
            $this->user,
            $this->password,
            $this->dbname
        );

        if ($this->conn->connect_error) {
            die('Connection failed: ' . $this->conn->connect_error);
        }

        $this->conn->set_charset('utf8mb4');
    }

    public function __destruct() {
        if ($this->conn) {
            $this->conn->close();
        }
    }
}

?>