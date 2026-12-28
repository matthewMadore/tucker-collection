<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Config;

/**
 * For emails to buyers. They come from an address that receives nothing
 * (MAIL_FROM_ADDRESS), so a buyer's reply goes to the store's real inbox
 * (MAIL_REPLY_TO_ADDRESS) instead of bouncing. None when it isn't set.
 */
trait RepliesToStore
{
    /**
     * @return list<Address>
     */
    protected function storeReplyTo(): array
    {
        $address = Config::get('mail.store_reply_to');

        return is_string($address) && $address !== ''
            ? [new Address($address, Config::string('mail.from.name'))]
            : [];
    }
}
