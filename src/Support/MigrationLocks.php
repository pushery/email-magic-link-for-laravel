<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\Schema;
use WeakMap;

/**
 * Bounds how long a migration of this package waits for a lock, and on PostgreSQL how long it may
 * hold one.
 *
 * The package's migrations run on the databases of the applications that install it, over tables
 * that already hold rows. An ALTER that cannot take its lock at once waits behind whatever holds
 * it, and every query that arrives afterwards waits behind the ALTER, so a change that takes
 * milliseconds can stall an application for as long as somebody's report runs. With a bound the
 * migration fails instead, and running it again is the remedy.
 *
 * Called first in the up() and down() of a migration that alters a table. On PostgreSQL the
 * settings are `SET LOCAL` and end with the transaction Laravel runs each migration in there, so no
 * other migration of the same run inherits them; a migration that sets `$withinTransaction` to
 * false runs outside one, where `SET LOCAL` changes nothing. MySQL has neither `SET LOCAL` nor a
 * statement bound for DDL, so the bound is a setting of the session there, and the value the
 * session had before is put back when the migration ends. MariaDB, which Laravel names a driver of
 * its own, keeps the same setting and takes the same bound. A later migration of the same run, the
 * application's own included, and the seeders of `migrate --seed` then wait as long as they did
 * without it. A migration that throws never announces its end, so the value also goes back when the
 * next migration starts and when the command ends. Under `migrate --pretend` nothing runs, so nothing
 * is read and nothing is put back.
 * SQLite takes no such locks.
 *
 * Internal: no migration of this package calls it. The first one that does makes it public again,
 * because a host that keeps the tables in migrations of its own copies the file, and the copy
 * runs in the host's own namespace.
 *
 * @internal
 */
final class MigrationLocks
{
    /**
     * The event the console announces at the end of a command, by name: this package does not require
     * the console component, and where it is not installed the event never comes.
     */
    private const string COMMAND_FINISHED = 'Illuminate\\Console\\Events\\CommandFinished';

    /**
     * The MySQL and MariaDB connections whose session waits to get its lock wait back, each with the
     * value it had before the bound.
     *
     * @var WeakMap<Connection, int>|null
     */
    private static ?WeakMap $restoring = null;

    /**
     * The dispatchers the one listener that puts the lock waits back is registered on.
     *
     * @var WeakMap<Dispatcher, true>|null
     */
    private static ?WeakMap $listening = null;

    public static function bound(): void
    {
        $connection = Schema::getConnection();
        $driver = $connection->getDriverName();

        if ($driver === 'pgsql') {
            // Three seconds to get the lock and thirty to hold it. An ALTER that rewrites nothing
            // passes either bound only when something else holds the table, and waiting longer
            // makes the queue behind it longer. A migration that rewrites a table on purpose sets
            // its own statement_timeout after this call.
            $connection->statement("SET LOCAL lock_timeout = '3s'");
            $connection->statement("SET LOCAL statement_timeout = '30s'");
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            self::restoreWhenTheMigrationEnds($connection);

            $connection->statement('SET SESSION lock_wait_timeout = 3');
        }
    }

    /**
     * Put the session's lock wait back once the migration that bounds it is over.
     *
     * Laravel announces the end of a migration with MigrationEnded, after up() or down() returns and on
     * the same connection, and announces nothing for one that throws. So the value goes back at the end
     * of the migration, at the start of the next one and at the end of the command, whichever comes
     * first, and once. It is read once per migration: a second call in the same migration would read the
     * bound itself, so it finds a restore already waiting and leaves it alone, and so does the first call
     * after a migration that threw, whose restore still holds the value from before.
     */
    private static function restoreWhenTheMigrationEnds(Connection $connection): void
    {
        $events = $connection->getEventDispatcher();
        $restoring = self::$restoring ??= new WeakMap;

        if ($events === null || $connection->pretending() || isset($restoring[$connection])) {
            return;
        }

        $previous = $connection->scalar('select @@session.lock_wait_timeout');

        if (! is_numeric($previous)) {
            return;
        }

        $restoring[$connection] = (int) $previous;

        self::listenOn($events);
    }

    /**
     * One listener per dispatcher, however many migrations bound the lock wait.
     */
    private static function listenOn(Dispatcher $events): void
    {
        $listening = self::$listening ??= new WeakMap;

        if (isset($listening[$events])) {
            return;
        }

        $listening[$events] = true;

        $events->listen(
            [MigrationEnded::class, MigrationStarted::class, self::COMMAND_FINISHED],
            static function () use ($events): void {
                self::putBack($events);
            },
        );
    }

    /**
     * Give each connection of this dispatcher that waits for it its lock wait back.
     */
    private static function putBack(Dispatcher $events): void
    {
        $restoring = self::$restoring ??= new WeakMap;
        $waiting = [];

        foreach ($restoring as $connection => $previous) {
            if ($connection->getEventDispatcher() === $events) {
                $waiting[] = [$connection, $previous];
            }
        }

        foreach ($waiting as [$connection, $previous]) {
            unset($restoring[$connection]);

            $connection->statement('SET SESSION lock_wait_timeout = ?', [$previous]);
        }
    }
}
