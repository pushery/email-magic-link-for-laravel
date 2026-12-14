<?php

declare(strict_types=1);

use EmailMagicLink\Support\TableLookup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pushery\SQLens\Attributes\NoSqlOnDriver;
use Pushery\SQLens\Attributes\RawSql;

/**
 * Reads the open invitations of a scope in their order on PostgreSQL.
 *
 * Invitation::openIn() asks for the invitations of one scope that are neither accepted nor revoked, oldest first. The
 * index of 0001_01_01_000007 leads with the scope and the two moments that close an invitation, then the order. The
 * planner of PostgreSQL does not take `accepted_at IS NULL` as a fixed value of the column, so it cannot read the
 * columns after it as the order, and it sorts every open invitation of the scope before it returns the first page.
 * On PostgreSQL this migration puts a partial index in its place: it holds the open invitations alone, by the scope
 * and the order, and a page of them is read in index order. MySQL and SQLite keep the index of 0001_01_01_000007.
 *
 * The statement is written out, because the schema builder has no partial index. Its names carry the table prefix
 * where the connection prefixes its indexes, as every other index of the package does.
 */
return new
#[NoSqlOnDriver('mysql', reason: 'MySQL keeps the index of 0001_01_01_000007, whose order it reads for a page of open invitations')]
class extends Migration
{
    private const string TABLE = 'email_magic_link_invitations';

    /**
     * The columns of the index of 0001_01_01_000007, which a rollback puts back.
     *
     * @var list<string>
     */
    private const array SCOPE_AND_STATE = ['scope', 'accepted_at', 'revoked_at', 'created_at', 'id'];

    public function up(): void
    {
        if (! $this->onPostgres()) {
            return;
        }

        if (! Schema::hasIndex(TableLookup::qualified(self::TABLE), $this->name('open_in_order'))) {
            $this->indexTheOpenInvitationsInOrder();
        }

        if (Schema::hasIndex(TableLookup::qualified(self::TABLE), $this->name('open_of_a_scope'))) {
            Schema::table(self::TABLE, function (Blueprint $blueprint): void {
                $blueprint->dropIndex($this->name('open_of_a_scope'));
            });
        }
    }

    public function down(): void
    {
        if (! $this->onPostgres()) {
            return;
        }

        if (! Schema::hasIndex(TableLookup::qualified(self::TABLE), self::SCOPE_AND_STATE)) {
            Schema::table(self::TABLE, function (Blueprint $blueprint): void {
                $blueprint->index(self::SCOPE_AND_STATE, $this->name('open_of_a_scope'));
            });
        }

        if (Schema::hasIndex(TableLookup::qualified(self::TABLE), $this->name('open_in_order'))) {
            Schema::table(self::TABLE, function (Blueprint $blueprint): void {
                $blueprint->dropIndex($this->name('open_in_order'));
            });
        }
    }

    /** Whether the table is there, on PostgreSQL. Every other engine keeps the index of 0001_01_01_000007. */
    private function onPostgres(): bool
    {
        return Schema::getConnection()->getDriverName() === 'pgsql' && TableLookup::exists(self::TABLE);
    }

    #[RawSql(
        reason: 'a partial index (WHERE accepted_at IS NULL AND revoked_at IS NULL), which the schema builder cannot express',
        interpolation: 'the names of the table and the index carry the table prefix of the connection, and no engine binds an identifier',
    )]
    private function indexTheOpenInvitationsInOrder(): void
    {
        $grammar = Schema::getConnection()->getSchemaGrammar();

        DB::statement(sprintf(
            'create index %s on %s (%s, %s, %s) where %s is null and %s is null',
            $grammar->wrap($this->name('open_in_order')),
            $grammar->wrapTable(self::TABLE),
            $grammar->wrap('scope'),
            $grammar->wrap('created_at'),
            $grammar->wrap('id'),
            $grammar->wrap('accepted_at'),
            $grammar->wrap('revoked_at'),
        ));
    }

    /** The name of an index of the table, with the table prefix where the connection puts it in front of its index names. */
    private function name(string $purpose): string
    {
        $connection = Schema::getConnection();
        $prefix = (bool) $connection->getConfig('prefix_indexes') ? $connection->getTablePrefix() : '';

        return $prefix.self::TABLE.'_'.$purpose.'_index';
    }
};
