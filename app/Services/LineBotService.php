<?php

declare(strict_types=1);

namespace App\Services;

use Hyperf\Di\Annotation\Inject;
use LINE\LINEBot;
use LINE\LINEBot\HTTPClient\CurlHTTPClient;

class LineBotService
{
    public CurlHTTPClient $curlHttpClient;

    public LINEBot $bot;

    public function __construct()
    {
        $this->curlHttpClient = new CurlHTTPClient(env('LINE_BOT_CHANNEL_ACCESS_TOKEN'));

        $this->bot = new LINEBot(
            $this->curlHttpClient,
            [
                'channelSecret' => env('LINE_BOT_CHANNEL_SECRET'),
            ]
        );
    }
}