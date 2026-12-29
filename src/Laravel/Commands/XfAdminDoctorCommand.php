<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Laravel\Commands;

use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use zxf\XfAdmin\Laravel\AssetController;
use zxf\XfAdmin\XfAdmin;

/**
 * XfAdmin 部署自检命令
 *
 * 针对「页面无样式 / 控制台 Refused to apply style or execute script (MIME text/html)」
 * 一类最常见的部署故障，一次性核对版本、资源目录、自托管路由与路由缓存新鲜度，
 * 并输出可直接执行的修复命令。
 *
 * 用法：
 *   php artisan xfadmin:doctor
 *   php artisan xfadmin:doctor --json
 */
class XfAdminDoctorCommand extends Command
{
    protected $signature = 'xfadmin:doctor {--json : 以 JSON 格式输出诊断结果}';

    protected $description = '检查 XfAdmin 静态资源发布、版本一致性与路由缓存状态';

    /** 页面渲染必需的核心静态资源（相对资源根目录） */
    private const CRITICAL_ASSETS = [
        'js/config.js',
        'js/vendors.min.js',
        'js/app.js',
        'js/xfadmin.js',
        'css/vendors.min.css',
        'css/app.min.css',
        'css/xfadmin.css',
        'images/auth.jpg',
    ];

    /**
     * 执行诊断
     */
    public function handle(): int
    {
        $report = $this->diagnose();

        if ($this->option('json')) {
            $this->line((string) json_encode(
                $report,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ));

            return $report['ok'] ? 0 : 1;
        }

        $this->info('XfAdmin 部署自检（版本 '.XfAdmin::VERSION.'）');
        $this->line('');
        foreach ($report['checks'] as $check) {
            $tag = match ($check['status']) {
                'ok' => '<info>[OK]</info>',
                'warn' => '<comment>[WARN]</comment>',
                default => '<error>[FAIL]</error>',
            };
            $this->line($tag.' '.$check['name'].'：'.$check['message']);
        }

        if ($report['suggestions'] !== []) {
            $this->line('');
            $this->comment('建议执行：');
            foreach ($report['suggestions'] as $suggestion) {
                $this->line('  '.$suggestion);
            }
        }

        $this->line('');
        if ($report['ok']) {
            $this->info('自检通过：未发现阻断性资源问题。');
        } else {
            $this->error('自检发现阻断性问题，请按上方建议修复。');
        }

        return $report['ok'] ? 0 : 1;
    }

    /**
     * 收集全部诊断项
     *
     * @return array{ok: bool, checks: array<int,array{name:string,status:string,message:string}>, suggestions: array<int,string>}
     */
    private function diagnose(): array
    {
        $checks = [];
        $suggestions = [];
        $add = static function (string $name, string $status, string $message) use (&$checks): void {
            $checks[] = ['name' => $name, 'status' => $status, 'message' => $message];
        };

        // 1. 版本一致性：代码常量 / 配置 / Composer 安装版本
        $configVersion = (string) Config::get('xfadmin.version', '');
        if ($configVersion === '' || $configVersion === XfAdmin::VERSION) {
            $add('版本一致性', 'ok', 'XfAdmin::VERSION = '.XfAdmin::VERSION.'，配置版本 = '.($configVersion === '' ? '(未设置，使用默认)' : $configVersion));
        } else {
            $add('版本一致性', 'warn', '代码版本 '.XfAdmin::VERSION.' 与 config/xfadmin.php 的 version '.$configVersion.' 不一致，浏览器 ?v= 缓存刷新可能错乱');
            $suggestions[] = 'php artisan vendor:publish --tag=xfadmin-config --force  （或手工同步 config/xfadmin.php 的 version）';
        }

        if (class_exists(InstalledVersions::class)) {
            try {
                $installed = InstalledVersions::getPrettyVersion('zxf/xfadmin');
                if (is_string($installed) && $installed !== '' && ! str_starts_with($installed, 'dev-')) {
                    $normalized = ltrim($installed, 'v');
                    if ($normalized !== XfAdmin::VERSION) {
                        $add('Composer 版本', 'warn', 'composer 安装版本 '.$installed.' 与代码版本号 '.XfAdmin::VERSION.' 不一致');
                    } else {
                        $add('Composer 版本', 'ok', 'composer 安装版本 '.$installed.' 与代码版本号一致');
                    }
                }
            } catch (\Throwable) {
                // 非 Composer 环境或无安装记录时跳过
            }
        }

        // 2. 资源前缀（本地路径才需要检查发布目录与自托管路由）
        $assetsUrl = (string) Config::get('xfadmin.assets_url', '/zxf/xfadmin');
        $isRemote = (bool) preg_match('#^https?://#', $assetsUrl);
        $prefix = AssetController::prefix();

        if ($isRemote) {
            $add('资源前缀', 'ok', '使用远程 CDN：'.$assetsUrl.'（跳过本地发布与自托管路由检查）');

            return ['ok' => $this->isHealthy($checks), 'checks' => $checks, 'suggestions' => $suggestions];
        }

        $add('资源前缀', 'ok', '本地前缀：'.$assetsUrl);

        $vendorDir = dirname(__DIR__, 3);
        $earlyAssetFile = $vendorDir.'/src/bootstrap/asset-server.php';
        $helpersSource = (string) @file_get_contents($vendorDir.'/src/helpers.php');
        $earlyReady = is_file($earlyAssetFile) && str_contains($helpersSource, 'bootstrap/asset-server.php');

        // 3. 自托管路由是否注册（未注册时由 autoload 阶段早期直通兜底）
        if (Route::has('xfadmin.assets')) {
            $add('自托管路由', 'ok', 'xfadmin.assets 已注册（GET '.$prefix.'/{path}）');
        } elseif ($earlyReady) {
            $add('自托管路由', 'warn', 'xfadmin.assets 未注册，但 Composer autoload 阶段早期直通已就绪，资源仍可从 vendor 正常加载');
            $suggestions[] = 'php artisan optimize:clear  （建议恢复 xfadmin.assets 路由以保持头信息一致）';
        } else {
            $add('自托管路由', 'fail', 'xfadmin.assets 未注册且早期直通缺失：'.$prefix.'/* 将返回 404 HTML');
            $suggestions[] = 'php artisan optimize:clear  &&  composer dump-autoload';
        }

        // 4. 路由缓存新鲜度：缓存早于 vendor 包文件说明升级后未清缓存
        $cacheFile = $this->findRouteCache();
        if ($cacheFile !== null) {
            $cacheTime = filemtime($cacheFile) ?: 0;
            $vendorTime = $this->newestMtime($vendorDir);
            if ($vendorTime > $cacheTime) {
                $add('路由缓存', 'warn', '路由缓存早于 vendor/zxf/xfadmin 文件，很可能缺少最新注册的资源路由');
                $suggestions[] = 'php artisan optimize:clear';
            } else {
                $add('路由缓存', 'ok', '路由缓存 fresh：'.basename($cacheFile));
            }
        } else {
            $add('路由缓存', 'ok', '未启用路由缓存');
        }

        // 5. 包内资源完整性
        $packageAssets = $vendorDir.'/resources/assets';
        $missingPackage = $this->missingFiles($packageAssets);
        if ($missingPackage === []) {
            $add('包内资源', 'ok', 'vendor/zxf/xfadmin/resources/assets 核心文件齐全');
        } else {
            $add('包内资源', 'fail', '缺少：'.implode('、', $missingPackage));
            $suggestions[] = 'composer reinstall zxf/xfadmin  （或重新发布 dist 归档）';
        }

        // 6. public 发布目录：推荐不发布、直接用 vendor 资源；若存在旧发布目录则会遮蔽自托管路由
        $publicDir = public_path($prefix);
        if (! is_dir($publicDir)) {
            $add('public 发布目录', 'ok', '未发布到 public/'.$prefix.'，直接使用 vendor 下资源');
        } elseif (is_link($publicDir) && realpath($publicDir) === realpath($packageAssets)) {
            $add('public 发布目录', 'ok', 'public/'.$prefix.' 为指向 vendor 的软链（不复制文件，composer 升级即生效）');
        } else {
            $missingPublic = $this->missingFiles($publicDir);
            if ($missingPublic !== []) {
                $add('public 发布目录', 'fail', 'public/'.$prefix.' 缺少：'.implode('、', $missingPublic).'（Web 服务器直出该目录会遮蔽 vendor 资源）');
                $suggestions[] = '移除 public/'.$prefix.' 目录（git 跟踪时用 git rm -r public/'.$prefix.'），改用 vendor 自托管路由';
            } else {
                $outdated = $this->outdatedFiles($publicDir, $packageAssets);
                if ($outdated !== []) {
                    $add('public 发布目录', 'warn', 'public/'.$prefix.' 与 vendor 资源不一致：'.implode('、', $outdated).'（Web 服务器优先直出旧文件）');
                } else {
                    $add('public 发布目录', 'warn', 'public/'.$prefix.' 已发布且当前与 vendor 一致，但升级 vendor 后会遮蔽新版本');
                }
                $suggestions[] = '如需直接使用 vendor 资源，请移除 public/'.$prefix.' 目录（git 跟踪时用 git rm -r public/'.$prefix.'）';
            }
        }

        // 7. 生产 composer 安装链路：早期直通 / 包发现 / autoload.files
        if ($earlyReady) {
            $add('早期资源直通', 'ok', 'src/bootstrap/asset-server.php 已由 helpers.php 引入，Web 请求不依赖路由缓存');
        } else {
            $add('早期资源直通', 'warn', '缺少早期直通兜底，过期 route:cache 时资源会 404');
            $suggestions[] = '确认安装的 zxf/xfadmin 含 src/bootstrap/asset-server.php 与更新后的 src/helpers.php';
        }

        $packagesCache = base_path('bootstrap/cache/packages.php');
        if (is_file($packagesCache)) {
            $packagesMap = (static function (string $file): array {
                $data = require $file;

                return is_array($data) ? $data : [];
            })($packagesCache);
            $providers = $packagesMap['zxf/xfadmin']['providers'] ?? [];
            if (is_array($providers) && in_array('zxf\\XfAdmin\\Laravel\\XfAdminServiceProvider', $providers, true)) {
                $add('包发现缓存', 'ok', 'bootstrap/cache/packages.php 已注册 XfAdminServiceProvider（Blade 指令与门面可用）');
            } else {
                $add('包发现缓存', 'warn', 'bootstrap/cache/packages.php 未包含 XfAdminServiceProvider，@xfHead/@xfScripts 等 Blade 指令可能缺失');
                $suggestions[] = 'php artisan package:discover --ansi';
            }
        }

        $autoloadFilesPath = $vendorDir.'/../../composer/autoload_files.php';
        if (is_file($autoloadFilesPath)) {
            $autoloadContent = (string) @file_get_contents($autoloadFilesPath);
            if (str_contains($autoloadContent, 'zxf/xfadmin/src/helpers.php')) {
                $add('Composer 自动加载', 'ok', 'autoload_files.php 已包含 helpers.php（早期直通可被加载）');
            } else {
                $add('Composer 自动加载', 'warn', 'autoload_files.php 未包含 helpers.php，早期直通不会触发');
                $suggestions[] = 'composer dump-autoload';
            }
        }

        if ($suggestions !== []) {
            $suggestions[] = '验证：php artisan xfadmin:doctor  &&  curl -I "'.($assetsUrl === '' ? '' : '/').$prefix.'/js/config.js?v='.XfAdmin::VERSION.'"';
        }

        return ['ok' => $this->isHealthy($checks), 'checks' => $checks, 'suggestions' => $suggestions];
    }

    /**
     * 查找已生成的路由缓存文件
     */
    private function findRouteCache(): ?string
    {
        foreach (['routes-v7.php', 'routes.php'] as $name) {
            $path = base_path('bootstrap/cache/'.$name);
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * 返回目录下最新文件修改时间（递归，最多扫描 vendor 包目录）
     */
    private function newestMtime(string $dir): int
    {
        $newest = 0;
        if (! is_dir($dir)) {
            return 0;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $newest = max($newest, $file->getMtime());
            }
        }

        return $newest;
    }

    /**
     * 检查目录中缺失的核心静态资源
     *
     * @return array<int,string>
     */
    private function missingFiles(string $dir): array
    {
        $missing = [];
        foreach (self::CRITICAL_ASSETS as $relative) {
            if (! is_file($dir.'/'.$relative)) {
                $missing[] = $relative;
            }
        }

        return $missing;
    }

    /**
     * 比对 public 发布目录与 vendor 包内核心资源的内容差异
     *
     * @return array<int,string>
     */
    private function outdatedFiles(string $publicDir, string $packageDir): array
    {
        $outdated = [];
        foreach (self::CRITICAL_ASSETS as $relative) {
            $published = $publicDir.'/'.$relative;
            $packaged = $packageDir.'/'.$relative;
            if (! is_file($published) || ! is_file($packaged)
                || md5_file($published) !== md5_file($packaged)
            ) {
                $outdated[] = $relative;
            }
        }

        return $outdated;
    }

    /**
     * @param  array<int,array{name:string,status:string,message:string}>  $checks
     */
    private function isHealthy(array $checks): bool
    {
        foreach ($checks as $check) {
            if ($check['status'] === 'fail') {
                return false;
            }
        }

        return true;
    }
}
