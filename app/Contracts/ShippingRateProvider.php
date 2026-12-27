<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Gateways\ShippingQuote;
use App\Models\ArtPiece;

/**
 * Where checkout gets the shipping cost: on the server, so the buyer can't
 * choose their own shipping price. Today a flat rate; a live carrier rate
 * (UPS, set aside on the keep/ups-shipping branch) plugs in here.
 */
interface ShippingRateProvider
{
    /**
     * @param  array<string, string>  $shippingAddress
     */
    public function quote(ArtPiece $piece, array $shippingAddress): ShippingQuote;
}
