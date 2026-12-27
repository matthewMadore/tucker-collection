<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Selling
    |--------------------------------------------------------------------------
    |
    | Off: the site is a gallery only. Prices still show, but the Buy button
    | is hidden, checkout is refused, and the Sales page leaves the admin
    | menu. Off by default, so a fresh deploy can never take orders by
    | accident.
    |
    */

    'enabled' => (bool) env('SHOP_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | "Site under construction" banner
    |--------------------------------------------------------------------------
    |
    | Shows "Site under construction: pieces aren't for sale yet." at the top
    | of every public page. Separate from selling, so the banner can stay up
    | while checkout is being tested, and come down on launch day by setting
    | SHOP_UNDER_CONSTRUCTION=false.
    |
    */

    'under_construction' => (bool) env('SHOP_UNDER_CONSTRUCTION', true),

];
