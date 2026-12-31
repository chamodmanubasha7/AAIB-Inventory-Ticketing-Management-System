#!/bin/bash
# Runs once, when the production database volume is created. "aaib:restore-test" restores backups into this
# one separate database to prove that they work. The application account gets no other extra rights.
MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql --user=root <<SQL
GRANT ALL PRIVILEGES ON \`aaib\\_test\\_restore\`.* TO '${MYSQL_USER}'@'%';
SQL
