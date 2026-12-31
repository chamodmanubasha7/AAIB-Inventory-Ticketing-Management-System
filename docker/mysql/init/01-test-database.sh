#!/bin/bash
# Runs once, when the database volume is created. Allows the application account to create the
# separate databases (aaib_test...) that the automated tests use. It gets no other extra rights.
# MYSQL_ROOT_PASSWORD is set by the MySQL image while it prepares a new volume.
MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql --user=root <<SQL
CREATE DATABASE IF NOT EXISTS aaib_test CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
GRANT ALL PRIVILEGES ON \`aaib\\_test%\`.* TO '${MYSQL_USER}'@'%';
SQL
