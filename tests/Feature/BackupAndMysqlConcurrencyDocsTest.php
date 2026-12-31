<?php

namespace Tests\Feature;

use Tests\TestCase;

class BackupAndMysqlConcurrencyDocsTest extends TestCase
{
    public function test_encrypted_backup_script_is_cron_safe_without_plaintext_secrets(): void
    {
        $scriptPath = base_path('scripts/backup-encrypted.sh');
        $this->assertFileExists($scriptPath);
        $script = file_get_contents($scriptPath);

        foreach ([
            'set -euo pipefail',
            'umask 077',
            'BACKUP_ENV_FILE',
            'DB_PASSWORD_FILE',
            'BACKUP_PASSPHRASE_FILE',
            'BACKUP_GPG_RECIPIENT',
            '--defaults-extra-file',
            'openssl enc -aes-256-cbc -salt -pbkdf2',
            'storage/app/private',
            'storage/app/public',
            'sha256sum',
            'BACKUP_RETENTION_DAYS',
            'BACKUP_WEEKLY_RETENTION_DAYS',
            'BACKUP_MONTHLY_RETENTION_DAYS',
            'BACKUP_KEEP_MINIMUM',
            'canonicalize_absolute_path',
            'Retensi per label',
            'flock -n',
            'mariadb-dump',
            '--set-gtid-purged=OFF',
        ] as $expected) {
            $this->assertStringContainsString($expected, $script);
        }

        // Secret tidak boleh lewat argumen perintah (terlihat di daftar
        // proses) dan tidak ada password yang ditanam di script.
        $this->assertStringNotContainsString('--password=', $script);
        $this->assertStringNotContainsString('-pass pass:', $script);
        $this->assertStringNotContainsString('--passphrase ', $script);

        $guide = file_get_contents(base_path('PANDUAN_BACKUP_RESTORE.md'));
        foreach ([
            'scripts/backup-encrypted.sh',
            'scripts/backup.env.example',
            'chmod 600',
            'MAILTO',
            'sha256sum -c',
            'openssl enc -d -aes-256-cbc -pbkdf2',
            'gpg --decrypt',
            '--label pre-deploy',
            '--label weekly',
            '--label monthly',
            'install -d -m 700 "$HOME/secure-backups"',
            'touch "$HOME/secure-backups/backup.log"',
            'Retensi dihitung **per',
            'dikanonisasi dulu (symlink dan komponen `..` diselesaikan)',
        ] as $expected) {
            $this->assertStringContainsString($expected, $guide);
        }

        $example = file_get_contents(base_path('scripts/backup.env.example'));
        $this->assertStringContainsString('DB_PASSWORD_FILE=', $example);
        $this->assertStringContainsString('BACKUP_WEEKLY_RETENTION_DAYS=56', $example);
        $this->assertStringContainsString('BACKUP_MONTHLY_RETENTION_DAYS=372', $example);
        $this->assertStringNotContainsString('DB_PASSWORD=', $example);
    }

    public function test_mysql_concurrency_config_is_tracked_documented_and_secret_free(): void
    {
        $configPath = base_path('phpunit.mysql.xml');
        $this->assertFileExists($configPath);
        $config = file_get_contents($configPath);

        foreach ([
            'tests/Concurrency/bootstrap.php',
            '<directory suffix="Test.php">tests/Concurrency</directory>',
            'name="DB_CONNECTION" value="mysql"',
            'name="DB_DATABASE" value="sahabat_perjalanan_testing"',
            'name="DB_USERNAME" value="sahabat_test"',
            'name="DB_HOST" value="127.0.0.1"',
            'name="DB_PORT" value="3306"',
            'name="DB_URL" value=""',
            'name="DB_SOCKET" value=""',
        ] as $expected) {
            $this->assertStringContainsString($expected, $config);
        }

        // Password hanya dari environment proses; bootstrap menolak
        // fallback .env.
        $this->assertStringNotContainsString('name="DB_PASSWORD"', $config);
        $bootstrap = file_get_contents(base_path('tests/Concurrency/bootstrap.php'));
        $this->assertStringContainsString("getenv('DB_PASSWORD')", $bootstrap);

        // Konfigurasi tanpa secret ini tidak boleh yatim di .gitignore.
        $gitignore = file_get_contents(base_path('.gitignore'));
        $this->assertStringNotContainsString("\n/phpunit.mysql.xml\n", "\n".$gitignore);

        $readme = file_get_contents(base_path('tests/Concurrency/README.md'));
        foreach ([
            'phpunit.mysql.xml',
            'sahabat_perjalanan_testing',
            'sahabat_test',
            'performance_schema',
            'vendor/bin/phpunit -c phpunit.mysql.xml',
            'Jangan pernah mengarahkan test ini ke database produksi',
            "$env:APP_ENV = 'testing'",
            'APP_ENV=testing DB_CONNECTION=mysql',
            'DB_URL= DB_SOCKET=',
        ] as $expected) {
            $this->assertStringContainsString($expected, $readme);
        }
    }
}
