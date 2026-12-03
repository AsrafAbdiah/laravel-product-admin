<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * "Column contains this text" searches where % and _ typed by the user are
 * plain characters, not LIKE wildcards: searching for "50%" finds names
 * containing "50%", not every name containing "50".
 *
 * The escape character is given explicitly (ESCAPE '!'), because MySQL
 * and SQLite (used by the tests) don't share a default.
 */
class Like
{
    /**
     * The LIKE pattern for "contains $term", with wildcards escaped.
     */
    public static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    /**
     * Add "$column contains $term" to the query. Pass a qualified column
     * ("products.name") when the query joins other tables.
     *
     * @template TQuery of Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function contains(Builder $query, string $column, string $term, string $boolean = 'and'): Builder
    {
        return $query->whereRaw($column.' like ? escape ?', [self::pattern($term), '!'], $boolean);
    }
}
