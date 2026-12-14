<?php

declare(strict_types=1);

use EmailMagicLink\Support\TableLookup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes the open invitations of a scope in the order a list of them reads.
 *
 * Invitation::openIn() asks for the invitations of one scope that are neither accepted nor revoked, oldest first.
 * The index leads with the scope, then the two moments that close an invitation, then the order. So the open rows
 * of a scope sit together, already sorted, however many closed ones the scope has gathered, and a page of them is
 * read in index order on MySQL. The planner of PostgreSQL does not take `accepted_at IS NULL` as a fixed value and sorts
 * the open rows instead, so 0001_01_01_000008 puts a partial index in this one's place there.
 *
 * Its name is written out, because the name Laravel derives from five columns runs past the 64 characters MySQL
 * allows. It is built the way Laravel builds a derived one: with the table prefix in front where the connection
 * prefixes its indexes, so two installations under different prefixes in one PostgreSQL schema do not share it.
 */
return new class extends Migration
{
    private const string TABLE = 'email_magic_link_invitations';

    /** @var list<string> */
    private const array COLUMNS = ['scope', 'accepted_at', 'revoked_at', 'created_at', 'id'];

    public function up(): void
    {
        if (! TableLookup::exists(self::TABLE) || Schema::hasIndex(TableLookup::qualified(self::TABLE), self::COLUMNS)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->index(self::COLUMNS, $this->name());
        });
    }

    public function down(): void
    {
        if (! TableLookup::exists(self::TABLE) || ! Schema::hasIndex(TableLookup::qualified(self::TABLE), self::COLUMNS)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropIndex($this->name());
        });
    }

    /** The name of the index, with the table prefix where the connection puts it in front of its index names. */
    private function name(): string
    {
        $connection = Schema::getConnection();
        $prefix = (bool) $connection->getConfig('prefix_indexes') ? $connection->getTablePrefix() : '';

        return $prefix.self::TABLE.'_open_of_a_scope_index';
    }
};
