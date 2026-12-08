<?php

use App\Models\Payment;
use App\Models\User;
use App\Services\BookingStatusService;
use App\Services\PaymentService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

$projectRoot = dirname(__DIR__, 3);
$action = $argv[1] ?? '';
$bookingId = (int) ($argv[2] ?? 0);
$paymentId = (int) ($argv[3] ?? 0);
$adminId = (int) ($argv[4] ?? 0);
$workspace = $argv[5] ?? '';
$workerName = $argv[6] ?? '';
$exitCode = 0;
$workspacePath = realpath($workspace);
$temporaryRoot = realpath(sys_get_temp_dir());
$workspaceIsSafe = false;

try {
    $databasePassword = getenv('DB_PASSWORD');

    if ($databasePassword === false || $databasePassword === '') {
        throw new RuntimeException('DB_PASSWORD is required; .env fallback is disabled.');
    }

    if ($temporaryRoot === false
        || $workspacePath === false
        || ! str_starts_with(
            strtolower($workspacePath),
            strtolower($temporaryRoot.DIRECTORY_SEPARATOR.'sahabat-mysql-concurrency-'),
        )) {
        throw new RuntimeException('Invalid isolated worker directory.');
    }
    $workspaceIsSafe = true;

    if (! in_array($action, ['verify', 'expire'], true)
        || $bookingId < 1
        || $paymentId < 1
        || $adminId < 1
        || ! preg_match('/^[a-z0-9-]+$/', $workerName)) {
        throw new RuntimeException('Invalid concurrency worker arguments.');
    }

    require $projectRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
    $app = require $projectRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
    $app->make(Kernel::class)->bootstrap();

    if (config('database.default') !== 'mysql'
        || config('database.connections.mysql.database') !== 'sahabat_perjalanan_testing'
        || config('database.connections.mysql.username') !== 'sahabat_test'
        || config('database.connections.mysql.host') !== '127.0.0.1'
        || (string) config('database.connections.mysql.port') !== '3306'
        || ! in_array(config('database.connections.mysql.url'), ['', null], true)
        || ! in_array(config('database.connections.mysql.unix_socket'), ['', null], true)
        || (string) config('database.connections.mysql.password') === '') {
        throw new RuntimeException('Worker database configuration is not the isolated MySQL testing target.');
    }

    $identity = DB::selectOne(
        'SELECT DATABASE() AS database_name, USER() AS connection_user, CURRENT_USER() AS authenticated_account, CONNECTION_ID() AS connection_id, @@port AS server_port, VERSION() AS server_version'
    );

    if ($identity->database_name !== 'sahabat_perjalanan_testing'
        || Str::before($identity->connection_user, '@') !== 'sahabat_test'
        || Str::before($identity->authenticated_account, '@') !== 'sahabat_test'
        || (string) $identity->server_port !== '3306'
        || ! str_starts_with($identity->server_version, '8.0.')) {
        throw new RuntimeException('Worker connected to an unexpected database.');
    }

    if ($action === 'verify') {
        $payment = Payment::query()->findOrFail($paymentId);
        $admin = User::query()->findOrFail($adminId);
    }

    writeMysqlConcurrencyMarker($workspacePath, $workerName.'.ready', [
        'event' => 'ready',
        'occurred_at' => microtime(true),
        'pid' => getmypid(),
        'connection_id' => (int) $identity->connection_id,
        'database_name' => $identity->database_name,
        'server_version' => $identity->server_version,
    ]);

    if (! waitForAnyMysqlConcurrencySignal($workspacePath, ['start-all', $workerName.'.start'], 15)) {
        throw new RuntimeException('Worker start signal timed out.');
    }

    writeMysqlConcurrencyMarker($workspacePath, $workerName.'.attempting', [
        'event' => 'attempting',
        'occurred_at' => microtime(true),
        'pid' => getmypid(),
        'connection_id' => (int) $identity->connection_id,
    ]);

    if ($action === 'verify') {
        try {
            app(PaymentService::class)->verify($payment, $admin);
            $outcome = 'approved';
        } catch (ValidationException) {
            $outcome = 'rejected';
        }
    } else {
        $expired = app(BookingStatusService::class)->expireIfElapsed($bookingId);
        $outcome = $expired ? 'expired' : 'skipped';
    }

    $finalIdentity = DB::selectOne(
        'SELECT DATABASE() AS database_name, CONNECTION_ID() AS connection_id, VERSION() AS server_version'
    );

    if ($finalIdentity->database_name !== $identity->database_name
        || (int) $finalIdentity->connection_id !== (int) $identity->connection_id
        || $finalIdentity->server_version !== $identity->server_version) {
        throw new RuntimeException('Worker database identity changed during the scenario.');
    }

    writeMysqlConcurrencyMarker($workspacePath, $workerName.'.result', [
        'event' => 'finished',
        'occurred_at' => microtime(true),
        'pid' => getmypid(),
        'connection_id' => (int) $finalIdentity->connection_id,
        'database_name' => $finalIdentity->database_name,
        'server_version' => $finalIdentity->server_version,
        'outcome' => $outcome,
    ]);
} catch (Throwable $exception) {
    $exitCode = 1;

    if ($workspaceIsSafe && preg_match('/^[a-z0-9-]+$/', $workerName)) {
        writeMysqlConcurrencyMarker($workspacePath, $workerName.'.result', [
            'event' => 'failed',
            'occurred_at' => microtime(true),
            'pid' => getmypid(),
            'outcome' => 'error',
            'exception' => $exception::class,
        ]);
    }
}

exit($exitCode);

/**
 * @param  array<string, float|int|string>  $data
 */
function writeMysqlConcurrencyMarker(string $directory, string $name, array $data): void
{
    $encoded = json_encode($data, JSON_THROW_ON_ERROR);

    if (file_put_contents($directory.DIRECTORY_SEPARATOR.$name.'.json', $encoded, LOCK_EX) === false) {
        throw new RuntimeException('Could not write a concurrency worker marker.');
    }
}

/**
 * @param  list<string>  $names
 */
function waitForAnyMysqlConcurrencySignal(string $directory, array $names, float $timeoutSeconds): bool
{
    $deadline = microtime(true) + $timeoutSeconds;

    do {
        foreach ($names as $name) {
            if (is_file($directory.DIRECTORY_SEPARATOR.$name.'.json')) {
                return true;
            }
        }

        usleep(10000);
    } while (microtime(true) < $deadline);

    return false;
}
