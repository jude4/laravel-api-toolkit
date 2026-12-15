<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Route files
    |--------------------------------------------------------------------------
    |
    | Laravel loads its standard route files during application boot. List
    | additional files here only when the application does not load them.
    |
    */
    'route_files' => [],

    /*
    |--------------------------------------------------------------------------
    | Route prefix
    |--------------------------------------------------------------------------
    |
    | Only routes beginning with this URI prefix are included. Set this to an
    | empty string to include every registered route.
    |
    */
    'prefix' => 'api',

    /*
    |--------------------------------------------------------------------------
    | Collection grouping
    |--------------------------------------------------------------------------
    |
    | Group requests by controller, by the first URI segment after the route
    | prefix, or set this to "none" to keep a flat collection.
    |
    */
    'group_by' => 'controller',

    /*
    |--------------------------------------------------------------------------
    | Route exclusions
    |--------------------------------------------------------------------------
    |
    | Matching routes are omitted when their name, URI, or middleware matches
    | one of these patterns. Use * as a wildcard.
    |
    */
    'exclude' => [
        'names' => [],
        'uris' => [],
        'middleware' => [],
    ],
];
