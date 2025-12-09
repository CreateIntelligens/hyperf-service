<?php

declare(strict_types=1);

namespace App\Aspect;

use App\Log;
use App\Services\ReportService;
use App\Services\SiteManager;
use Hyperf\Di\Annotation\Aspect;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Di\Annotation\Inject;
use Hyperf\Di\Aop\AbstractAspect;
use Hyperf\Di\Aop\ProceedingJoinPoint;
use Hyperf\HttpServer\Contract\RequestInterface;
use Psr\Container\ContainerInterface;

/**
 * Intercepts all methods of ReportService to fan-out execution across multiple sites.
 * - ReportService methods remain site-agnostic: they receive a specific Model instance (with connection already set), dates, ...
 * - This aspect resolves target sites, clones the model arg per site, sets connection and executes in parallel.
 * - It then merges results by default if shape has ['data' => array], else returns site=>result map.
 */
#[Aspect]
class ReportServiceSitesAspect extends AbstractAspect
{
    #[Inject]
    protected SiteManager $siteManager;

    public array $classes = [
        'App\Services\ReportService::_newFollow',
    ];

    public function process(ProceedingJoinPoint $proceedingJoinPoint)
    {
        $arguments = $proceedingJoinPoint->getArguments();
        
        // 1. 使用反射獲取方法簽名
        $reflectionMethod = $proceedingJoinPoint->getReflectMethod();
        $parameters = $reflectionMethod->getParameters();
        
        // 2. 找出 BotLog 類型的參數位置
        $botlogIndex = null;
        foreach ($parameters as $index => $param) {
            $type = $param->getType();
            if ($type instanceof \ReflectionNamedType) {
                $typeName = $type->getName();
                // 檢查是否為 BotLog 類型
                if ($typeName === 'App\\Model\\BotLog' || 
                    $typeName === \App\Model\BotLog::class ||
                    is_subclass_of($typeName, \App\Model\BotLog::class)) {
                    $botlogIndex = $index;
                    break;
                }
            }
        }

        // 如果沒有找到 BotLog 類型參數，直接執行原方法
        if ($botlogIndex === null) {
            Log::get()->warning('ReportServiceSitesAspect: No BotLog parameter found', [
                'method' => $reflectionMethod->getName(),
            ]);
            return $proceedingJoinPoint->process();
        }
        
        // 3. 遍歷所有啟用的站點
        $sites = $this->siteManager->enabled();
        
        if (empty($sites)) {
            Log::get()->warning('ReportServiceSitesAspect: No enabled sites found');
            return ['sites' => [], 'data' => []];
        }
        
        $results = [];

        foreach ($sites as $siteCode => $siteConfig) {
            try {
                // 4. 為每個站點建立新的 BotLog 實例
                $connectionName = $siteConfig['connection'];
                $siteBotlog = new \App\Model\BotLog();
                $siteBotlog->setConnection($connectionName);
                
                // 5. 替換參數陣列中的 BotLog（將 null 替換為實際實例）
                $siteArguments = $arguments;
                $siteArguments[$botlogIndex] = $siteBotlog;

                // 6. 重寫 ProceedingJoinPoint 的 arguments（使用 Hyperf 期望的格式）
                $proceedingJoinPoint->arguments = $this->buildArguments($siteArguments);

                // 7. 調用原始方法（不觸發 Aspect，避免無限遞迴）
                $result = $proceedingJoinPoint->processOriginalMethod();

                $results[$siteCode] = $result;
            } catch (\Throwable $e) {
                Log::get()->error('ReportServiceSitesAspect: Error processing site', [
                    'site' => $siteCode,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
                // 繼續處理其他站點
                $results[$siteCode] = [
                    'error' => $e->getMessage(),
                    'data' => [],
                ];
            }
        }

        return $results;
    }

    /**
     * 建立 ProceedingJoinPoint 期望的參數格式
     */
    private function buildArguments(array $args): array
    {
        return [
            'keys' => $args,
            'order' => array_keys($args),
        ];
    }

}
