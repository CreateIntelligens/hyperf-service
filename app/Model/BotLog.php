<?php

declare(strict_types=1);

namespace App\Model;

/**
 * BotLog model for table `bot_log`.
 *
 * Columns (suggested):
 * - id (bigint unsigned, primary key)
 * - input (json)
 * - output (json)
 * - client_user (json)
 * - response_header (json)
 * - input_msg_at (datetime)
 * - response_at (datetime)
 * - created_at / updated_at (timestamps)
 */
class BotLog extends Model
{
    /** @var string */
    protected ?string $table = 'bot_log';

    /**
     * Attribute casting.
     */
    protected array $casts = [
        'input' => 'array',
        'output' => 'array',
        'client_user' => 'array',
        'response_header' => 'array',
        'input_msg_at' => 'datetime',
        'response_at' => 'datetime',
    ];
}
