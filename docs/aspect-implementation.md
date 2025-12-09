# ReportServiceSitesAspect 實作說明

## 概述

此 Aspect 實現了多站點 (multi-site) 的資料查詢 fan-out 功能。當呼叫 `ReportService::_newFollow()` 方法時，會自動：

1. 偵測方法參數中的 `BotLog` 模型類型
2. 遍歷所有啟用的站點
3. 為每個站點建立獨立的 `BotLog` 實例並設定對應的資料庫連線
4. 執行查詢並收集結果
5. 合併多站點結果返回

## 技術實作

### 核心邏輯

```php
public function process(ProceedingJoinPoint $proceedingJoinPoint)
{
    // 1. 使用反射分析方法參數類型
    $reflectionMethod = $proceedingJoinPoint->getReflectMethod();
    $parameters = $reflectionMethod->getParameters();
    
    // 2. 找出 BotLog 類型的參數位置
    foreach ($parameters as $index => $param) {
        $type = $param->getType();
        if ($type instanceof \ReflectionNamedType) {
            $typeName = $type->getName();
            if ($typeName === 'App\\Model\\BotLog') {
                $botlogIndex = $index;
                break;
            }
        }
    }
    
    // 3. 遍歷所有站點並執行
    $sites = $this->siteManager->enabled();
    foreach ($sites as $siteCode => $siteConfig) {
        $siteBotlog = new \App\Model\BotLog();
        $siteBotlog->setConnection($siteConfig['connection']);
        
        // 替換參數並執行
        $siteArguments = $arguments;
        $siteArguments[$botlogIndex] = $siteBotlog;
        
        $result = $reflectionMethod->invokeArgs($instance, $siteArguments);
        $results[$siteCode] = $result;
    }
    
    return $this->mergeResults($results);
}
```

### 為什麼使用反射？

因為 `newFollow()` 方法呼叫 `_newFollow(null, $startDate, $endDate)` 時，第一個參數傳入的是 `null`。

使用 `getArguments()` 得到的是：
```php
[null, '2025-12-01', '2025-12-07']
```

無法用 `instanceof` 檢查 `null` 是否為 `BotLog` 類型。

使用反射可以分析**方法簽名的類型提示**：
```php
public function _newFollow(?BotLog $botlog, ?string $startDate, ?string $endDate)
                          ^^^^^^^^
                          透過反射可以得知這個參數的類型
```

## 配置的站點

在 `config/autoload/sites.php` 中配置：

```php
'sites' => [
    'ds' => [
        'connection' => 'ds',
        'enabled' => env('DB_DS_HOST', '') !== '',
        'meta' => ['label' => '銀座白石'],
    ],
    'cyi' => [
        'connection' => 'cyi',
        'enabled' => env('DB_CYI_HOST', '') !== '',
        'meta' => ['label' => '嘉義博覽會'],
    ]
]
```

## 執行流程

1. Controller 呼叫 `ReportService::newFollow($startDate, $endDate)`
2. `newFollow()` 內部呼叫 `_newFollow(null, $startDate, $endDate)`
3. Aspect 攔截 `_newFollow()` 方法
4. Aspect 使用反射分析參數，發現第一個參數類型為 `BotLog`
5. 遍歷啟用的站點（ds, cyi）：
   - 為 ds 站點建立 `BotLog` 實例並設定連線為 'ds'
   - 執行查詢取得 ds 站點的資料
   - 為 cyi 站點建立 `BotLog` 實例並設定連線為 'cyi'
   - 執行查詢取得 cyi 站點的資料
6. 合併兩個站點的結果並返回

## 返回格式

```php
[
    'sites' => ['ds', 'cyi'],
    'data' => [
        // ds 站點的資料
        ['date' => '2025-12-01', 'client_user_id' => 'U123', 'cnt' => 5],
        ['date' => '2025-12-01', 'client_user_id' => 'U456', 'cnt' => 3],
        // cyi 站點的資料
        ['date' => '2025-12-01', 'client_user_id' => 'U789', 'cnt' => 2],
        // ...
    ]
]
```

## 錯誤處理

- 如果某個站點查詢失敗，會記錄錯誤日誌但繼續處理其他站點
- 失敗的站點會返回 `['error' => '錯誤訊息', 'data' => []]`
- 所有站點處理完成後才返回結果

## 日誌記錄

Aspect 會記錄以下資訊：

- 每個站點的處理狀態（站點代碼、連線名稱、方法名稱）
- 任何處理過程中的錯誤
- 如果沒有找到 BotLog 參數會記錄警告

## 測試方式

1. 確保環境變數中設定了站點的資料庫連線資訊
2. 呼叫 API endpoint (例如 `/api/report/new-follow`)
3. 檢查返回的結果是否包含多個站點的資料
4. 查看日誌檔 `runtime/logs/hyperf-*.log` 確認執行過程

## 避免無限遞迴的關鍵

### 問題

如果使用反射的 `invokeArgs()` 方法：
```php
$instance = $proceedingJoinPoint->getInstance();
$result = $reflectionMethod->invokeArgs($instance, $siteArguments);
```

這個 `$instance` 是**被 AOP 代理過的物件**，調用它會再次觸發 Aspect，造成無限遞迴：
```
Aspect → invokeArgs() → 觸發 Aspect → invokeArgs() → ...
```

### 解決方案：使用 `processOriginalMethod()`

Hyperf 的 `ProceedingJoinPoint` 提供了 `processOriginalMethod()` 方法，可以直接執行**原始方法**而不經過 AOP 代理：

```php
// 重寫參數
$proceedingJoinPoint->arguments = $this->buildArguments($siteArguments);

// 調用原始方法（不觸發 Aspect）
$result = $proceedingJoinPoint->processOriginalMethod();
```

**關鍵點：**
1. `processOriginalMethod()` 會清除 pipeline (`$this->pipe = null`)
2. 直接執行原始的 Closure，完全繞過 AOP
3. 必須按照 Hyperf 的格式重寫 `arguments`：
   ```php
   [
       'keys' => [參數陣列],
       'order' => [參數索引順序]
   ]
   ```

## 注意事項

- ✅ 使用 `processOriginalMethod()` 避免 AOP 遞迴攔截
- ✅ 每個站點使用獨立的資料庫連線
- ✅ 結果合併策略可以根據需求調整 `mergeResults()` 方法
- ⚠️ 參數必須按照 Hyperf 格式（包含 `keys` 和 `order`）重寫
- ⚠️ 每次調用 `processOriginalMethod()` 都會修改 `$proceedingJoinPoint->arguments`
