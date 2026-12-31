<?php

namespace App\Commands;

use App\Validation\PasswordRules;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class CreateAdmin extends BaseCommand
{
    protected $group       = 'AAIB';
    protected $name        = 'aaib:create-admin';
    protected $description = 'Creates a Super Admin account.';

    public function run(array $params)
    {
        $db   = db_connect();
        $role = $db->table('roles')->where('slug', 'super_admin')->get()->getRowArray();
        if (! $role) {
            CLI::error('Run "php spark db:seed InitialSeeder" first.');

            return EXIT_ERROR;
        }
        $data = [
            'employee_no' => trim(CLI::prompt('Employee ID', null, 'required|max_length[30]|is_unique[users.employee_no]')),
            'full_name'   => trim(CLI::prompt('Full name', null, 'required|max_length[150]')),
            'email'       => trim(CLI::prompt('E-mail', null, 'required|valid_email|is_unique[users.email]')),
        ];
        $rules = new PasswordRules();
        do {
            $password = $this->hiddenPrompt('Password (at least 10 characters, upper and lower case, number)');
            $error    = null;
            $ok       = $rules->strong_password($password, $error);
            if (! $ok) {
                CLI::error($error);
            }
        } while (! $ok);

        $now = date('Y-m-d H:i:s');
        $db->table('users')->insert($data + [
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role_id' => $role['id'], 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            'branch_id' => $db->table('branches')->orderBy('id')->get()->getRowArray()['id'], 'job_position' => 'System Administrator',
        ]);
        service('audit')->log('user_created', 'users', (int) $db->insertID(), $data['full_name'] . ' (command line)');
        CLI::write('Super Admin created. You can sign in now.', 'green');

        return EXIT_SUCCESS;
    }

    /** The typed password stays invisible in a Linux terminal, which includes the Docker container. */
    private function hiddenPrompt(string $label): string
    {
        $hide = DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN);
        if ($hide) {
            CLI::write('The password is not shown while you type.');
            shell_exec('stty -echo');
        }
        try {
            return CLI::prompt($label);
        } finally {
            if ($hide) {
                shell_exec('stty echo');
                CLI::newLine();
            }
        }
    }
}
