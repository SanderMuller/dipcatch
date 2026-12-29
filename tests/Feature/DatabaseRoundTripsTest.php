<?php declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * A prepared statement costs three round trips to the database, against one
 * for a query sent with its values beside it. In production each trip takes
 * milliseconds, and a page runs dozens of queries.
 */
it('sends a query with its values in one trip, without preparing a statement', function (): void {
    $statement = DB::connection()->getPdo()->prepare('select ?::int as answer, ?::text as label');
    // Kept in a variable: PDO drops a prepared statement with its object.
    $statement->execute([42, "it's"]);

    expect($statement->fetch(PDO::FETCH_ASSOC))->toBe(['answer' => 42, 'label' => "it's"])
        ->and(DB::scalar("select count(*) from pg_prepared_statements where statement like '%as answer%' and statement not like '%pg_prepared_statements%'"))->toBe(0);
});
