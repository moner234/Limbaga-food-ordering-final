<?php
declare(strict_types=1);

/** Shared database handle. Documents come back as plain PHP arrays. */
function db(): MongoDB\Database
{
    static $database = null;
    if ($database === null) {
        $client = new MongoDB\Client(
            env('MONGO_URI', 'mongodb://127.0.0.1:27017'),
            ['serverSelectionTimeoutMS' => 5000],
            ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']]
        );
        $database = $client->selectDatabase(env('MONGO_DB', 'limbaga_food_ordering'));
    }
    return $database;
}

function col(string $name): MongoDB\Collection
{
    return db()->selectCollection($name);
}

/**
 * Create the indexes the app relies on. Safe to run many times. An index that already exists
 * with different options (for example from an older version of the app) is skipped and reported.
 * Returns a list of warnings.
 */
function ensure_indexes(): array
{
    $wanted = [
        ['users',     ['username' => 1],                    ['unique' => true, 'collation' => ['locale' => 'en', 'strength' => 2]]],
        ['customers', ['email_lower' => 1],                 ['unique' => true]],
        ['orders',    ['created_at' => -1],                 []],
        ['orders',    ['status' => 1, 'created_at' => 1],   []],
        ['orders',    ['customer_id' => 1, 'created_at' => -1], []],
    ];
    $warnings = [];
    foreach ($wanted as [$collection, $keys, $options]) {
        try {
            col($collection)->createIndex($keys, $options);
        } catch (MongoDB\Driver\Exception\ServerException $e) {
            $warnings[] = "$collection " . json_encode($keys) . ': ' . $e->getMessage();
        }
    }
    return $warnings;
}

/** MongoDB has no auto-increment, so order numbers (#0001, #0002...) come from a counter. */
function next_sequence(string $name): int
{
    $doc = col('counters')->findOneAndUpdate(
        ['_id' => $name],
        ['$inc' => ['seq' => 1]],
        ['upsert' => true, 'returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
    );
    return (int) $doc['seq'];
}
