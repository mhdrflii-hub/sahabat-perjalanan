<?php

namespace Tests\Concurrency;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MySqlBookingConcurrencyTest extends TestCase
{
    private const TEST_DATABASE = 'sahabat_perjalanan_testing';

    private const TEST_DATABASE_USER = 'sahabat_test';

    private const WORKER_PATH = __DIR__.DIRECTORY_SEPARATOR.'Support'.DIRECTORY_SEPARATOR.'mysql-concurrency-worker.php';

    /**
     * @var array<string, int|string>|null
     */
    private ?array $fixture = null;

    private ?string $workspace = null;

    /**
     * @var array<string, Process>
     */
    private array $workers = [];

    /**
     * @var array<string, array<string, int|string>>
     */
    private array $workerReports = [];

    /**
     * @var list<array{sequence: int, event: string, details: array<string, mixed>}>
     */
    private array $events = [];

    private int $connectionId;

    private string $serverVersion;

    private bool $parentTransactionOpen = false;

    private bool $scenarioReported = false;

    private string $scenarioName = '';

    /**
     * @var list<array<string, int|string>>
     */
    private array $lockWaitEvidence = [];

    private bool $lockWaitVerified = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSafeConnectionConfiguration();

        $identity = DB::selectOne(
            'SELECT DATABASE() AS database_name, USER() AS connection_user, CURRENT_USER() AS authenticated_account, CONNECTION_ID() AS connection_id, @@port AS server_port, VERSION() AS server_version'
        );

        $this->assertSame(self::TEST_DATABASE, $identity->database_name);
        $this->assertSame(self::TEST_DATABASE_USER, Str::before($identity->authenticated_account, '@'));
        $this->assertSame(self::TEST_DATABASE_USER, Str::before($identity->connection_user, '@'));
        $this->assertSame('3306', (string) $identity->server_port);
        $this->assertTrue(str_starts_with($identity->server_version, '8.0.'));

        $this->connectionId = (int) $identity->connection_id;
        $this->serverVersion = (string) $identity->server_version;

        $tables = DB::select(
            'SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ?',
            ['BASE TABLE'],
        );

        $this->assertNotEmpty($tables, 'The MySQL testing database has no migrated tables.');

        foreach ($tables as $table) {
            $this->assertSame(
                'INNODB',
                strtoupper((string) $table->engine),
                'Table '.$table->table_name.' must use InnoDB for row-lock testing.',
            );
        }
    }

    public function test_expired_payment_verification_races_expiry_with_both_workers_waiting_on_the_booking_lock(): void
    {
        $this->runScenario(
            'expired_booking_verification_vs_expiry',
            expired: true,
            workers: [
                'verify' => 'verify',
                'expire' => 'expire',
            ],
            expectation: function (array $results, array $snapshot): bool {
                return $results['verify']['outcome'] === 'rejected'
                    && in_array($results['expire']['outcome'], ['expired', 'skipped'], true)
                    && $snapshot['booking']['status'] === BookingStatus::Expired->value
                    && $snapshot['payment']['status'] === PaymentStatus::Expired->value
                    && $snapshot['payment']['verified_at'] === null;
            },
        );
    }

    public function test_active_payment_verification_races_expiry_with_both_workers_waiting_on_the_booking_lock(): void
    {
        $this->runScenario(
            'active_booking_verification_vs_expiry',
            expired: false,
            workers: [
                'verify' => 'verify',
                'expire' => 'expire',
            ],
            expectation: function (array $results, array $snapshot): bool {
                return $results['verify']['outcome'] === 'approved'
                    && $results['expire']['outcome'] === 'skipped'
                    && $snapshot['booking']['status'] === BookingStatus::Confirmed->value
                    && $snapshot['payment']['status'] === PaymentStatus::Verified->value;
            },
        );
    }

    public function test_two_payment_verifications_race_with_both_workers_waiting_on_the_booking_lock(): void
    {
        $this->runScenario(
            'double_payment_verification',
            expired: false,
            workers: [
                'verify-first' => 'verify',
                'verify-second' => 'verify',
            ],
            expectation: function (array $results, array $snapshot): bool {
                $outcomes = [
                    $results['verify-first']['outcome'],
                    $results['verify-second']['outcome'],
                ];

                return count(array_filter($outcomes, fn (string $outcome): bool => $outcome === 'approved')) === 1
                    && count(array_filter($outcomes, fn (string $outcome): bool => $outcome === 'rejected')) === 1
                    && $snapshot['booking']['status'] === BookingStatus::Confirmed->value
                    && $snapshot['payment']['status'] === PaymentStatus::Verified->value
                    && $this->countActivityEvent($snapshot['activity_logs'], 'payment.verified') === 1;
            },
        );
    }

    public function test_verification_is_observed_waiting_on_an_innodb_booking_row_lock(): void
    {
        $this->runScenario(
            'single_verification_row_lock_proof',
            expired: false,
            workers: [
                'verify' => 'verify',
            ],
            expectation: function (array $results, array $snapshot): bool {
                return $results['verify']['outcome'] === 'approved'
                    && $snapshot['booking']['status'] === BookingStatus::Confirmed->value
                    && $snapshot['payment']['status'] === PaymentStatus::Verified->value
                    && $this->countActivityEvent($snapshot['activity_logs'], 'payment.verified') === 1;
            },
        );
    }

    protected function tearDown(): void
    {
        try {
            $this->stopWorkers();
            $this->releaseParentLock(commit: false);

            if ($this->fixture !== null) {
                $this->assertSafeConnectionConfiguration();
                $this->assertLiveDatabaseTarget();

                DB::transaction(function (): void {
                    ActivityLog::query()
                        ->where(function ($query): void {
                            $query
                                ->where(function ($bookingLogs): void {
                                    $bookingLogs
                                        ->where('subject_type', (new Booking)->getMorphClass())
                                        ->where('subject_id', $this->fixture['booking_id']);
                                })
                                ->orWhere(function ($paymentLogs): void {
                                    $paymentLogs
                                        ->where('subject_type', (new Payment)->getMorphClass())
                                        ->where('subject_id', $this->fixture['payment_id']);
                                });
                        })
                        ->delete();

                    Payment::query()->whereKey($this->fixture['payment_id'])->delete();
                    Booking::query()->whereKey($this->fixture['booking_id'])->delete();
                    Car::query()->whereKey($this->fixture['car_id'])->delete();
                    User::query()->whereKey($this->fixture['admin_id'])->delete();
                });
            }

            $this->removeWorkspace();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * @param  array<string, string>  $workers
     * @param  \Closure(array<string, array<string, mixed>>, array<string, mixed>): bool  $expectation
     */
    private function runScenario(string $name, bool $expired, array $workers, \Closure $expectation): void
    {
        $this->scenarioName = $name;
        $this->events = [];
        $this->workerReports = [];
        $this->scenarioReported = false;
        $this->lockWaitEvidence = [];
        $this->lockWaitVerified = false;

        try {
            $this->fixture = $this->createFixture($expired);
            $this->recordEvent('fixture_committed', ['booking_id' => $this->fixture['booking_id']]);

            $this->assertLockMetadataAvailable();
            $this->holdFixtureBookingLock();
            $this->startContenders($workers);

            $waiterConnectionIds = array_map(
                fn (array $worker): int => (int) $worker['connection_id'],
                $this->workerReports,
            );
            $lockWaitEvidence = $this->observeLockWaits($waiterConnectionIds);
            $lockWaitVerified = $this->allWaitersObserved($waiterConnectionIds, $lockWaitEvidence);
            $this->lockWaitEvidence = $lockWaitEvidence;
            $this->lockWaitVerified = $lockWaitVerified;

            $this->recordEvent(
                $lockWaitVerified ? 'all_workers_observed_waiting_on_innodb_lock' : 'lock_wait_not_fully_observed',
                ['lock_waits' => $lockWaitEvidence],
            );

            $this->releaseParentLock(commit: true);
            $results = $this->awaitWorkerResults();
            $snapshot = $this->captureFixtureSnapshot();

            $workersSucceeded = $this->allWorkersSucceeded($results);
            $scenarioPassed = $lockWaitVerified
                && $workersSucceeded
                && $expectation($results, $snapshot);

            $this->recordEvent('final_state_captured', [
                'booking_status' => $snapshot['booking']['status'],
                'payment_status' => $snapshot['payment']['status'],
                'activity_log_count' => count($snapshot['activity_logs']),
            ]);

            $this->emitScenarioReport($scenarioPassed ? 'PASS' : 'FAIL', $snapshot);

            $this->assertSame(
                'PASS',
                $scenarioPassed ? 'PASS' : 'FAIL',
                'Concurrency scenario failed; see MYSQL_CONCURRENCY_REPORT output.',
            );
        } catch (LockMetadataUnavailableException $exception) {
            $this->stopWorkers();
            $this->releaseParentLock(commit: false);
            $this->recordEvent('lock_wait_metadata_unavailable', ['reason' => $exception->getMessage()]);

            $snapshot = $this->fixture === null ? $this->emptySnapshot() : $this->captureFixtureSnapshot();
            $this->emitScenarioReport('NOT VERIFIED', $snapshot, $exception->getMessage());

            $this->markTestSkipped('NOT VERIFIED: '.$exception->getMessage());
        } catch (\Throwable $exception) {
            $this->recordEvent('scenario_error', ['exception' => $exception::class]);

            if (! $this->scenarioReported) {
                $this->emitScenarioReport(
                    'FAIL',
                    $this->fixture === null ? $this->emptySnapshot() : $this->captureFixtureSnapshot(),
                    $exception::class,
                );
            }

            throw $exception;
        } finally {
            $this->stopWorkers();
            $this->releaseParentLock(commit: false);
        }
    }

    private function assertSafeConnectionConfiguration(): void
    {
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('mysql', config('database.connections.mysql.driver'));
        $this->assertSame(self::TEST_DATABASE, config('database.connections.mysql.database'));
        $this->assertSame(self::TEST_DATABASE_USER, config('database.connections.mysql.username'));
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('3306', (string) config('database.connections.mysql.port'));
        $this->assertContains(config('database.connections.mysql.url'), ['', null]);
        $this->assertContains(config('database.connections.mysql.unix_socket'), ['', null]);
        $this->assertNotSame('', (string) config('database.connections.mysql.password'));
    }

    private function assertLiveDatabaseTarget(): void
    {
        $identity = DB::selectOne(
            'SELECT DATABASE() AS database_name, CURRENT_USER() AS authenticated_account, @@port AS server_port'
        );

        $this->assertSame(self::TEST_DATABASE, $identity->database_name);
        $this->assertSame(self::TEST_DATABASE_USER, Str::before($identity->authenticated_account, '@'));
        $this->assertSame('3306', (string) $identity->server_port);
    }

    private function assertLockMetadataAvailable(): void
    {
        try {
            DB::select(
                'SELECT COUNT(*) AS visible_lock_waits
                FROM performance_schema.data_lock_waits AS waits
                JOIN performance_schema.threads AS requesting_thread ON requesting_thread.THREAD_ID = waits.REQUESTING_THREAD_ID
                JOIN performance_schema.threads AS blocking_thread ON blocking_thread.THREAD_ID = waits.BLOCKING_THREAD_ID
                JOIN performance_schema.data_locks AS requested_lock
                    ON requested_lock.ENGINE = waits.ENGINE
                    AND requested_lock.ENGINE_LOCK_ID = waits.REQUESTING_ENGINE_LOCK_ID
                JOIN performance_schema.data_locks AS blocking_lock
                    ON blocking_lock.ENGINE = waits.ENGINE
                    AND blocking_lock.ENGINE_LOCK_ID = waits.BLOCKING_ENGINE_LOCK_ID'
            );
        } catch (QueryException $exception) {
            if ($this->isLockMetadataUnavailable($exception)) {
                throw new LockMetadataUnavailableException(
                    'SELECT access to MySQL 8 performance_schema lock metadata is unavailable (MySQL error '
                    .(int) ($exception->errorInfo[1] ?? 0).').',
                    previous: $exception,
                );
            }

            throw $exception;
        }
    }

    private function isLockMetadataUnavailable(QueryException $exception): bool
    {
        return in_array((int) ($exception->errorInfo[1] ?? 0), [1044, 1142, 1143, 1146], true);
    }

    /**
     * @return array<string, int|string>
     */
    private function createFixture(bool $expired): array
    {
        return DB::transaction(function () use ($expired): array {
            $suffix = Str::lower(Str::random(16));
            $car = Car::query()->create([
                'name' => 'Concurrency Test '.$suffix,
                'slug' => 'concurrency-test-'.$suffix,
                'is_active' => true,
            ]);
            $admin = User::query()->create([
                'name' => 'Concurrency Test Admin',
                'email' => 'concurrency-'.$suffix.'@example.test',
                'password' => Str::random(64),
                'role' => 'admin',
            ]);
            $booking = Booking::query()->create([
                'reference' => 'SP-'.Str::upper(Str::random(10)),
                'car_id' => $car->id,
                'service_type' => 'self_drive',
                'pickup_date' => today()->addDays(3),
                'return_date' => today()->addDays(4),
                'pickup_location' => 'Concurrency test pickup',
                'return_location' => 'Concurrency test return',
                'customer_name' => 'Concurrency Test Customer',
                'customer_whatsapp' => '081234567890',
                'status' => BookingStatus::PaymentVerification,
                'total_price' => 1000,
                'pricing_snapshot' => ['total' => 1000],
                'tracking_token_hash' => hash('sha256', Str::random(64)),
                'expires_at' => $expired ? now()->subMinute() : now()->addHour(),
            ]);
            $payment = Payment::query()->create([
                'booking_id' => $booking->id,
                'amount' => 1000,
                'proof_path' => 'concurrency-tests/'.$suffix.'.jpg',
                'status' => PaymentStatus::Pending,
            ]);

            return [
                'booking_id' => $booking->id,
                'payment_id' => $payment->id,
                'car_id' => $car->id,
                'admin_id' => $admin->id,
            ];
        });
    }

    private function holdFixtureBookingLock(): void
    {
        DB::beginTransaction();
        $this->parentTransactionOpen = true;

        Booking::query()
            ->whereKey($this->fixture['booking_id'])
            ->lockForUpdate()
            ->firstOrFail();

        $this->recordEvent('parent_acquired_booking_row_lock', [
            'pid' => getmypid(),
            'connection_id' => $this->connectionId,
            'server_version' => $this->serverVersion,
        ]);
    }

    /**
     * @param  array<string, string>  $workers
     */
    private function startContenders(array $workers): void
    {
        $this->createWorkspace();

        foreach ($workers as $name => $action) {
            $this->startWorker($name, $action);
        }

        foreach (array_keys($workers) as $name) {
            $ready = $this->awaitJson($name.'.ready');
            $this->assertSame((int) $this->workers[$name]->getPid(), (int) $ready['pid']);
            $this->workerReports[$name] = array_merge($this->workerReports[$name], [
                'pid' => (int) $ready['pid'],
                'connection_id' => (int) $ready['connection_id'],
                'database_name' => (string) $ready['database_name'],
                'server_version' => (string) $ready['server_version'],
            ]);

            $this->recordEvent('worker_ready', [
                'worker' => $name,
                'pid' => $ready['pid'],
                'connection_id' => $ready['connection_id'],
            ]);
        }

        $processIds = array_column($this->workerReports, 'pid');
        $connectionIds = array_column($this->workerReports, 'connection_id');

        $this->assertCount(count($workers), array_unique($processIds));
        $this->assertCount(count($workers), array_unique($connectionIds));

        foreach ($this->workerReports as $name => $worker) {
            $this->assertSame(self::TEST_DATABASE, $worker['database_name']);
            $this->assertSame($this->serverVersion, $worker['server_version']);
            $this->assertNotSame(getmypid(), (int) $worker['pid']);
            $this->assertNotSame($this->connectionId, (int) $worker['connection_id']);
        }

        $this->recordEvent('all_workers_ready', ['worker_count' => count($workers)]);
        $this->signal('start-all');
        $this->recordEvent('start_barrier_released');

        foreach (array_keys($workers) as $name) {
            $attempting = $this->awaitJson($name.'.attempting');

            $this->recordEvent('worker_entering_operation', [
                'worker' => $name,
                'pid' => $attempting['pid'],
                'connection_id' => $attempting['connection_id'],
                'worker_timestamp' => $attempting['occurred_at'],
            ]);
        }
    }

    /**
     * @param  list<int>  $waiterConnectionIds
     * @return list<array<string, int|string>>
     */
    private function observeLockWaits(array $waiterConnectionIds): array
    {
        $deadline = microtime(true) + 10;
        $lastEvidence = [];

        do {
            $lastEvidence = $this->queryLockWaits($waiterConnectionIds);

            if ($this->allWaitersObserved($waiterConnectionIds, $lastEvidence)) {
                return $lastEvidence;
            }

            foreach (array_keys($this->workers) as $name) {
                if (is_file($this->markerPath($name.'.result'))) {
                    $this->recordEvent('worker_finished_before_lock_wait_was_observed', ['worker' => $name]);

                    return $lastEvidence;
                }
            }

            usleep(25000);
        } while (microtime(true) < $deadline);

        return $lastEvidence;
    }

    /**
     * @param  list<int>  $waiterConnectionIds
     * @return list<array<string, int|string>>
     */
    private function queryLockWaits(array $waiterConnectionIds): array
    {
        $placeholders = implode(', ', array_fill(0, count($waiterConnectionIds), '?'));

        try {
            $rows = DB::select(
                'SELECT DISTINCT
                    requesting_thread.PROCESSLIST_ID AS waiting_connection_id,
                    blocking_thread.PROCESSLIST_ID AS blocking_connection_id,
                    requested_lock.OBJECT_SCHEMA AS object_schema,
                    requested_lock.OBJECT_NAME AS object_name,
                    requested_lock.INDEX_NAME AS index_name,
                    requested_lock.LOCK_TYPE AS lock_type,
                    requested_lock.LOCK_MODE AS requested_lock_mode,
                    requested_lock.LOCK_STATUS AS requested_lock_status,
                    blocking_lock.LOCK_MODE AS blocking_lock_mode,
                    blocking_lock.LOCK_STATUS AS blocking_lock_status
                FROM performance_schema.data_lock_waits AS waits
                JOIN performance_schema.threads AS requesting_thread ON requesting_thread.THREAD_ID = waits.REQUESTING_THREAD_ID
                JOIN performance_schema.threads AS blocking_thread ON blocking_thread.THREAD_ID = waits.BLOCKING_THREAD_ID
                JOIN performance_schema.data_locks AS requested_lock
                    ON requested_lock.ENGINE = waits.ENGINE
                    AND requested_lock.ENGINE_LOCK_ID = waits.REQUESTING_ENGINE_LOCK_ID
                JOIN performance_schema.data_locks AS blocking_lock
                    ON blocking_lock.ENGINE = waits.ENGINE
                    AND blocking_lock.ENGINE_LOCK_ID = waits.BLOCKING_ENGINE_LOCK_ID
                WHERE requesting_thread.PROCESSLIST_ID IN ('.$placeholders.')
                    AND blocking_thread.PROCESSLIST_ID = ?
                    AND requested_lock.OBJECT_SCHEMA = ?
                    AND requested_lock.OBJECT_NAME = ?
                    AND requested_lock.LOCK_TYPE = ?
                    AND blocking_lock.OBJECT_SCHEMA = ?
                    AND blocking_lock.OBJECT_NAME = ?
                    AND blocking_lock.LOCK_TYPE = ?',
                [
                    ...$waiterConnectionIds,
                    $this->connectionId,
                    self::TEST_DATABASE,
                    'bookings',
                    'RECORD',
                    self::TEST_DATABASE,
                    'bookings',
                    'RECORD',
                ],
            );
        } catch (QueryException $exception) {
            if ($this->isLockMetadataUnavailable($exception)) {
                throw new LockMetadataUnavailableException(
                    'MySQL lock-wait metadata became unavailable during observation (MySQL error '
                    .(int) ($exception->errorInfo[1] ?? 0).').',
                    previous: $exception,
                );
            }

            throw $exception;
        }

        return array_map(static fn (object $row): array => (array) $row, $rows);
    }

    /**
     * @param  list<int>  $waiterConnectionIds
     * @param  list<array<string, int|string>>  $evidence
     */
    private function allWaitersObserved(array $waiterConnectionIds, array $evidence): bool
    {
        $observedIds = array_map(
            static fn (array $row): int => (int) $row['waiting_connection_id'],
            $evidence,
        );
        $expectedIds = array_values(array_unique($waiterConnectionIds));
        $observedIds = array_values(array_unique($observedIds));
        sort($expectedIds);
        sort($observedIds);

        if ($expectedIds !== $observedIds) {
            return false;
        }

        foreach ($evidence as $row) {
            if ((int) $row['blocking_connection_id'] !== $this->connectionId
                || $row['object_schema'] !== self::TEST_DATABASE
                || $row['object_name'] !== 'bookings'
                || $row['lock_type'] !== 'RECORD'
                || $row['requested_lock_status'] !== 'WAITING'
                || $row['blocking_lock_status'] !== 'GRANTED') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function awaitWorkerResults(): array
    {
        $results = [];

        foreach (array_keys($this->workers) as $name) {
            $result = $this->awaitJson($name.'.result');
            $process = $this->workers[$name];
            $process->wait();
            $exitCode = $process->getExitCode();
            $identityVerified = (int) ($result['connection_id'] ?? 0)
                    === (int) $this->workerReports[$name]['connection_id']
                && ($result['database_name'] ?? '') === self::TEST_DATABASE
                && ($result['server_version'] ?? '') === $this->serverVersion;

            $results[$name] = $result + [
                'exit_code' => $exitCode,
                'identity_verified' => $identityVerified,
            ];
            $this->workerReports[$name] = array_merge(
                $this->workerReports[$name],
                [
                    'outcome' => (string) ($result['outcome'] ?? 'missing'),
                    'exit_code' => (int) ($exitCode ?? -1),
                    'exception' => (string) ($result['exception'] ?? ''),
                    'identity_verified' => $identityVerified ? 'true' : 'false',
                ],
            );

            $this->recordEvent('worker_finished', [
                'worker' => $name,
                'outcome' => $result['outcome'] ?? 'missing',
                'exit_code' => $exitCode,
            ]);
        }

        return $results;
    }

    /**
     * @param  array<string, array<string, mixed>>  $results
     */
    private function allWorkersSucceeded(array $results): bool
    {
        foreach ($results as $result) {
            if (($result['exit_code'] ?? -1) !== 0
                || ($result['outcome'] ?? '') === 'error'
                || ($result['identity_verified'] ?? false) !== true) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function captureFixtureSnapshot(): array
    {
        $booking = Booking::query()->findOrFail($this->fixture['booking_id']);
        $payment = Payment::query()->findOrFail($this->fixture['payment_id']);
        $activityLogs = ActivityLog::query()
            ->where(function ($query): void {
                $query
                    ->where(function ($bookingLogs): void {
                        $bookingLogs
                            ->where('subject_type', (new Booking)->getMorphClass())
                            ->where('subject_id', $this->fixture['booking_id']);
                    })
                    ->orWhere(function ($paymentLogs): void {
                        $paymentLogs
                            ->where('subject_type', (new Payment)->getMorphClass())
                            ->where('subject_id', $this->fixture['payment_id']);
                    });
            })
            ->orderBy('id')
            ->get(['id', 'event', 'subject_type', 'subject_id', 'properties'])
            ->map(static fn (ActivityLog $log): array => [
                'id' => $log->id,
                'event' => $log->event,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'properties' => $log->properties,
            ])
            ->all();

        return [
            'booking' => [
                'id' => $booking->id,
                'status' => $booking->status->value,
            ],
            'payment' => [
                'id' => $payment->id,
                'status' => $payment->status->value,
                'verified_at' => $payment->verified_at?->toISOString(),
            ],
            'activity_logs' => $activityLogs,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $logs
     */
    private function countActivityEvent(array $logs, string $event): int
    {
        return count(array_filter(
            $logs,
            static fn (array $log): bool => $log['event'] === $event,
        ));
    }

    private function releaseParentLock(bool $commit): void
    {
        if (! $this->parentTransactionOpen) {
            return;
        }

        if ($commit) {
            DB::commit();
        } else {
            DB::rollBack();
        }

        $this->parentTransactionOpen = false;
        $this->recordEvent($commit ? 'parent_lock_committed' : 'parent_lock_rolled_back');
    }

    private function recordEvent(string $event, array $details = []): void
    {
        $this->events[] = [
            'sequence' => count($this->events) + 1,
            'event' => $event,
            'details' => $details,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function emitScenarioReport(
        string $status,
        array $snapshot,
        ?string $reason = null,
    ): void {
        $report = [
            'scenario' => $this->scenarioName,
            'status' => $status,
            'reason' => $reason,
            'parent_lock_owner' => [
                'pid' => getmypid(),
                'connection_id' => $this->connectionId,
            ],
            'workers' => $this->workerReports,
            'events' => $this->events,
            'lock_wait_verified' => $this->lockWaitVerified,
            'lock_wait_evidence' => $this->lockWaitEvidence,
            'final_state' => $snapshot,
        ];

        fwrite(
            STDERR,
            'MYSQL_CONCURRENCY_REPORT '.json_encode(
                $report,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            ).PHP_EOL,
        );
        $this->scenarioReported = true;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySnapshot(): array
    {
        return [
            'booking' => null,
            'payment' => null,
            'activity_logs' => [],
        ];
    }

    private function createWorkspace(): string
    {
        if ($this->workspace !== null) {
            return $this->workspace;
        }

        $this->workspace = sys_get_temp_dir()
            .DIRECTORY_SEPARATOR
            .'sahabat-mysql-concurrency-'
            .Str::uuid();

        if (! mkdir($this->workspace, 0700)) {
            throw new RuntimeException('Could not create the isolated concurrency worker directory.');
        }

        return $this->workspace;
    }

    private function startWorker(string $name, string $action): Process
    {
        $database = config('database.connections.mysql');
        $databasePassword = (string) $database['password'];

        if ($databasePassword === '') {
            throw new RuntimeException('DB_PASSWORD is required; the MySQL concurrency worker will not use .env fallback.');
        }

        $environment = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) $database['host'],
            'DB_PORT' => (string) $database['port'],
            'DB_DATABASE' => (string) $database['database'],
            'DB_USERNAME' => (string) $database['username'],
            'DB_PASSWORD' => $databasePassword,
            'DB_SOCKET' => '',
            'DB_URL' => '',
        ];

        $process = new Process([
            PHP_BINARY,
            self::WORKER_PATH,
            $action,
            (string) $this->fixture['booking_id'],
            (string) $this->fixture['payment_id'],
            (string) $this->fixture['admin_id'],
            $this->createWorkspace(),
            $name,
        ], dirname(__DIR__, 2), $environment);
        $process->setTimeout(25);
        $process->start();
        $this->workerReports[$name] = [
            'pid' => (int) $process->getPid(),
            'connection_id' => 0,
            'database_name' => self::TEST_DATABASE,
            'server_version' => $this->serverVersion,
            'outcome' => 'starting',
            'exit_code' => -1,
        ];

        return $this->workers[$name] = $process;
    }

    /**
     * @return array<string, float|int|string>
     */
    private function awaitJson(string $name, float $timeoutSeconds = 15): array
    {
        $path = $this->markerPath($name);
        $deadline = microtime(true) + $timeoutSeconds;
        $workerName = strstr($name, '.', true);

        while (microtime(true) < $deadline) {
            if (is_file($path)) {
                $contents = file_get_contents($path);
                $data = is_string($contents) ? json_decode($contents, true) : null;

                if (! is_array($data)) {
                    throw new RuntimeException('Concurrency worker produced an invalid coordination result.');
                }

                return $data;
            }

            if ($workerName !== false
                && isset($this->workers[$workerName])
                && ! $this->workers[$workerName]->isRunning()) {
                throw new RuntimeException('Concurrency worker exited before producing its coordination marker.');
            }

            usleep(10000);
        }

        throw new RuntimeException('Timed out waiting for a concurrency worker coordination marker.');
    }

    private function signal(string $name): void
    {
        if ($this->workspace === null) {
            throw new RuntimeException('Concurrency worker directory has not been created.');
        }

        if (file_put_contents($this->markerPath($name), '1', LOCK_EX) === false) {
            throw new RuntimeException('Could not signal a concurrency worker.');
        }
    }

    private function markerPath(string $name): string
    {
        if ($this->workspace === null) {
            throw new RuntimeException('Concurrency worker directory has not been created.');
        }

        return $this->workspace.DIRECTORY_SEPARATOR.$name.'.json';
    }

    private function stopWorkers(): void
    {
        foreach ($this->workers as $worker) {
            if ($worker->isRunning()) {
                $worker->stop(1);
            }
        }
    }

    private function removeWorkspace(): void
    {
        if ($this->workspace === null || ! is_dir($this->workspace)) {
            return;
        }

        $temporaryRoot = realpath(sys_get_temp_dir());
        $workspacePath = realpath($this->workspace);

        if ($temporaryRoot === false
            || $workspacePath === false
            || ! str_starts_with(
                strtolower($workspacePath),
                strtolower($temporaryRoot.DIRECTORY_SEPARATOR.'sahabat-mysql-concurrency-'),
            )) {
            throw new RuntimeException('Refusing to remove a path outside the isolated concurrency worker directory.');
        }

        if (! File::deleteDirectory($workspacePath)) {
            throw new RuntimeException('Could not remove the isolated concurrency worker directory.');
        }
    }
}

final class LockMetadataUnavailableException extends RuntimeException {}
