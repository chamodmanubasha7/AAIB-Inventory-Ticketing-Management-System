<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** "Remember me": one row for each browser that stays signed in. */
class CreateRememberTokens extends Migration
{
    public function up()
    {
        $this->db->query("CREATE TABLE remember_tokens (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            selector CHAR(24) NOT NULL UNIQUE COMMENT 'Finds the row',
            token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the secret part; the secret itself is only in the cookie',
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_remember_expires (expires_at),
            CONSTRAINT fk_remember_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS remember_tokens');
    }
}
