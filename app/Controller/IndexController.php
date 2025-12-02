<?php

declare(strict_types=1);

namespace App\Controller;

use App\Log;
use App\Services\LineBotService;
use Hyperf\Guzzle\ClientFactory;
use Hyperf\Di\Annotation\Inject;
use Hyperf\HttpServer\Annotation\AutoController;
use LINE\LINEBot\MessageBuilder\TextMessageBuilder;
use LINE\LINEBot\QuickReplyBuilder\QuickReplyMessageBuilder;
use LINE\LINEBot\QuickReplyBuilder\ButtonBuilder\QuickReplyButtonBuilder;
use LINE\LINEBot\TemplateActionBuilder\MessageTemplateActionBuilder;

#[AutoController()]
class IndexController extends AbstractController
{
    #[Inject]
    protected ClientFactory $clientFactory;

    #[Inject]
    protected LineBotService $lineBotService;

    public function reply()
    {
        $inputs = $this->request->inputs(['question', 'quickReply', 'replyToken']);

        go(function () use ($inputs) {
            try {
                Log::get()->info('Background task started', [
                    'question' => $inputs['question'] ?? null,
                    'quickReply' => $inputs['quickReply'] ?? null,
                    'replyToken' => $inputs['replyToken'] ?? null,
                ]);

                $client = $this->clientFactory->create([
                    'timeout' => 60, // extend timeout to reduce timeout errors
                    'connect_timeout' => 10,
                ]);

                $response = $client->post(getenv('AI_REPLY_URL'), [
                    'headers' => [
                        'Authorization' => 'Bearer ' . getenv('AI_REPLY_API_KEY'),
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                    ],
                    'json' => [
                        'messages' => [
                            [
                                'role' => 'user',
                                'content' => (string)($inputs['question'] ?? ''),
                            ],
                        ],
                    ],
                ]);

                if ($response->getStatusCode() === 200) {
                    $body = (string) $response->getBody();
                    Log::get()->info('fastgpt response', ['response' => $body]);

                    $result = json_decode($body, true);
                    $text = $result['choices'][0]['message']['content'] ?? '';

                    $textBuilder = new TextMessageBuilder($text);

                    // Parse quick replies from input (accept array or JSON string)
                    $quickReply = $inputs['quickReply'] ?? [];
                    Log::get()->info('quickReply raw input', [
                        'type' => gettype($inputs['quickReply'] ?? null),
                        'value' => $inputs['quickReply'] ?? null,
                    ]);
                    if (is_string($quickReply)) {
                        $decoded = json_decode($quickReply, true);
                        if (json_last_error() === JSON_ERROR_NONE) {
                            $quickReply = $decoded;
                        }
                    }

                    if (is_array($quickReply) && ! empty($quickReply)) {
                        $items = [];
                        foreach ($quickReply as $item) {
                            $label = '';
                            $textVal = '';

                            if (is_string($item)) {
                                // Simple string form
                                $label = trim((string) $item);
                                $textVal = trim((string) $item);
                            } elseif (is_array($item)) {
                                // LINE official format with action object
                                if (isset($item['action']) && is_array($item['action'])) {
                                    $actionArr = $item['action'];
                                    $type = (string)($actionArr['type'] ?? '');
                                    if ($type === 'message') {
                                        $label = trim((string)($actionArr['label'] ?? ''));
                                        $textVal = trim((string)($actionArr['text'] ?? ''));
                                    } else {
                                        // Other action types could be supported here (postback/uri). Fallback to label/text if provided.
                                        $label = trim((string)($actionArr['label'] ?? ''));
                                        $textVal = trim((string)($actionArr['text'] ?? ''));
                                    }
                                } else {
                                    // Flat array form
                                    $label = isset($item['label']) ? trim((string) $item['label']) : '';
                                    $textVal = isset($item['text']) ? trim((string) $item['text']) : '';
                                }
                            } else {
                                continue;
                            }

                            // Fallbacks to satisfy LINE API: text must be non-empty; label max 20 chars
                            if ($label === '' && $textVal !== '') {
                                $label = mb_substr($textVal, 0, 20);
                            }
                            if ($textVal === '' && $label !== '') {
                                $textVal = $label;
                            }
                            if ($label === '' && $textVal === '') {
                                $label = '選項';
                                $textVal = '選項';
                            }

                            $label = mb_substr($label, 0, 20);

                            $action = new MessageTemplateActionBuilder($label, $textVal);
                            $items[] = new QuickReplyButtonBuilder($action);
                        }

                        // Build a QuickReplyBuilder if there are items, then pass as 2nd param to TextMessageBuilder
                        $quickReplyBuilder = ! empty($items) ? new QuickReplyMessageBuilder($items) : null;

                        // Rebuild TextMessageBuilder with quick reply (v7: pass in constructor)
                        $textBuilder = new TextMessageBuilder($text, $quickReplyBuilder);
                    }

                    $resp = $this->lineBotService->bot->replyMessage($inputs['replyToken'], $textBuilder);
                    if (! $resp->isSucceeded()) {
                        Log::get()->error('LINE replyMessage failed', [
                            'status' => $resp->getHTTPStatus(),
                            'body' => $resp->getRawBody(),
                        ]);
                    }
                } else {
                    Log::get()->error('API request failed', ['status' => $response->getStatusCode()]);
                }
            } catch (\Throwable $e) {
                Log::get()->error('Background task error', [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
            }
        });
    }
}
