# 日誌配置說明

## 問題描述

在開發過程中，你可能會看到大量的 DEBUG 日誌訊息，特別是 Model 事件相關的日誌：

```
[DEBUG] Event Hyperf\Database\Model\Events\Retrieved handled by ...
```

這些日誌在以下情況會大量產生：
1. 執行資料庫查詢時（每筆記錄都會觸發 Retrieved 事件）
2. 調用 Model 的 `toArray()` 方法
3. 日誌級別設為 DEBUG

## 日誌級別說明

Monolog 支援以下日誌級別（從低到高）：

- **DEBUG** (100) - 詳細的調試訊息
- **INFO** (200) - 一般資訊訊息
- **NOTICE** (250) - 正常但重要的訊息
- **WARNING** (300) - 警告訊息
- **ERROR** (400) - 錯誤訊息
- **CRITICAL** (500) - 嚴重錯誤
- **ALERT** (600) - 必須立即處理
- **EMERGENCY** (700) - 系統不可用

## 調整日誌級別

### 方案 1：調整為 INFO 級別（推薦）

編輯 `config/autoload/logger.php`：

```php
<?php

return [
    'default' => [
        'handler' => [
            'class' => Monolog\Handler\RotatingFileHandler::class,
            'constructor' => [
                'filename' => BASE_PATH . '/runtime/logs/hyperf.log',
                'level' => Monolog\Level::Info,  // 改為 Info
            ],
        ],
        'formatter' => [
            'class' => Monolog\Formatter\LineFormatter::class,
            'constructor' => [
                'format' => null,
                'dateFormat' => null,
                'allowInlineLineBreaks' => true,
            ],
        ],
    ],
];
```

### 方案 2：根據環境變數動態調整

```php
<?php

return [
    'default' => [
        'handler' => [
            'class' => Monolog\Handler\RotatingFileHandler::class,
            'constructor' => [
                'filename' => BASE_PATH . '/runtime/logs/hyperf.log',
                'level' => env('LOG_LEVEL', 'info'),  // 從 .env 讀取
            ],
        ],
        'formatter' => [
            'class' => Monolog\Formatter\LineFormatter::class,
            'constructor' => [
                'format' => null,
                'dateFormat' => null,
                'allowInlineLineBreaks' => true,
            ],
        ],
    ],
];
```

然後在 `.env` 文件中設定：

```bash
# 開發環境
LOG_LEVEL=debug

# 生產環境
LOG_LEVEL=info
```

### 方案 3：針對特定 Channel 調整

如果只想降低 Model 事件的日誌級別，可以配置不同的 logger channel：

```php
<?php

return [
    'default' => [
        'handler' => [
            'class' => Monolog\Handler\RotatingFileHandler::class,
            'constructor' => [
                'filename' => BASE_PATH . '/runtime/logs/hyperf.log',
                'level' => Monolog\Level::Info,
            ],
        ],
        'formatter' => [
            'class' => Monolog\Formatter\LineFormatter::class,
            'constructor' => [
                'format' => null,
                'dateFormat' => null,
                'allowInlineLineBreaks' => true,
            ],
        ],
    ],
    'sql' => [
        'handler' => [
            'class' => Monolog\Handler\RotatingFileHandler::class,
            'constructor' => [
                'filename' => BASE_PATH . '/runtime/logs/sql.log',
                'level' => Monolog\Level::Debug,  // SQL 保持 DEBUG
            ],
        ],
        'formatter' => [
            'class' => Monolog\Formatter\LineFormatter::class,
            'constructor' => [
                'format' => null,
                'dateFormat' => null,
                'allowInlineLineBreaks' => true,
            ],
        ],
    ],
];
```

## 已修復的問題

在 `ReportService::_newFollow()` 方法中，已移除會觸發 Model 事件的 `toArray()` 調用：

### 修復前（會觸發事件）：
```php
Log::get()->info("parameters: ", [
    'BotLog' => $botlog->toArray(),  // ❌ 會觸發 Retrieved 事件
    'startDate' => $startDate,
    'endDate' => $endDate,
]);
```

### 修復後（不觸發事件）：
```php
Log::get()->info("ReportService::_newFollow parameters: ", [
    'connection' => $botlog ? $botlog->getConnectionName() : null,  // ✅ 只獲取連線名稱
    'startDate' => $startDate,
    'endDate' => $endDate,
]);
```

## 建議

1. **開發環境**：使用 `INFO` 或 `DEBUG` 級別，方便調試
2. **測試環境**：使用 `INFO` 級別
3. **生產環境**：使用 `WARNING` 或 `ERROR` 級別，減少日誌量
4. 避免在日誌中調用 Model 的 `toArray()`、`toJson()` 等方法
5. 定期清理舊日誌文件

## 日誌輪轉

`RotatingFileHandler` 會自動輪轉日誌文件，預設保留最近的日誌。如需調整保留天數：

```php
'constructor' => [
    'filename' => BASE_PATH . '/runtime/logs/hyperf.log',
    'maxFiles' => 30,  // 保留 30 天
    'level' => Monolog\Level::Info,
],
