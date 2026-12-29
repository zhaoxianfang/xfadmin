<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Laravel;

use Composer\InstalledVersions;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use zxf\XfAdmin\Assets\Assets;
use zxf\XfAdmin\Laravel\Commands\XfAdminDoctorCommand;
use zxf\XfAdmin\Laravel\Commands\XfAdminLinkCommand;
use zxf\XfAdmin\XfAdmin;

/**
 * Laravel 11 / 12 / 13 服务提供者
 *
 * 发布资源：
 *   php artisan vendor:publish --tag=xfadmin-assets
 *   php artisan vendor:publish --tag=xfadmin-config
 *
 * 自动接线（Laravel 优先，不造轮子）：
 *  - CSRF 令牌：自动读 Laravel 的 `csrf_token()`，表单组件无需再手工 setCsrfResolver
 *  - 路由名解析：自动接入 `route()`，`XfAdmin::assetRoute('@admin.dashboard')` 直接可用
 *  - 校验错误：自动接入 `session('errors')`（MessageBag），表单字段传 `name` 即可回显错误
 *  - 闪烁消息：`@xfToasts` / `@xfFlash` 将 `session('status'|'success'|'error'|'warning'|'info')` 渲染为 Toast
 *
 * Blade 指令：
 *
 *   @xfHead                      —— <head> 中输出 CSS
 *
 *   @xfScripts                   —— </body> 前输出 JS
 *
 *   @xf('card', ['title'=>'x'])  —— 渲染任意组件
 *
 *   @xfToasts                    —— 输出 session 闪烁消息为 Toast（读取 XfAdmin::validationErrors 同源错误袋）
 *
 *   @xfError('email')            —— 输出单个字段的校验错误文本（带 escape）
 *
 * 兼容性：Laravel 11 / 12 / 13；所有可选特性均带 `class_exists` / `method_exists` 守卫，
 * 框架能力缺失时静默降级，不抛异常。
 */
class XfAdminServiceProvider extends ServiceProvider
{
    /**
     * register（public实例方法）
     *
     * @return void result
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/xfadmin.php', 'xfadmin');

        $this->app->singleton('xfadmin', function ($app) {
            XfAdmin::config($app['config']->get('xfadmin', []));

            return new XfAdmin;
        });
    }

    /**
     * boot（public实例方法）
     *
     * @return void result
     */
    public function boot(): void
    {
        // 应用配置（未解析 singleton 时也生效）
        XfAdmin::config($this->app['config']->get('xfadmin', []));

        $this->wireLaravelResolvers();

        if ($this->app->runningInConsole()) {
            $this->registerPublishes();
            $this->commands([XfAdminDoctorCommand::class, XfAdminLinkCommand::class]);
        }

        $this->registerAssetRoute();
        $this->registerBladeDirectives();
        $this->registerOctaneReset();

        // 将 zxf/xfadmin 版本信息添加到 Laravel about 命令输出中（guarded：AboutCommand 在精简环境/早期版本可能缺失）
        $this->registerAboutCommand();
    }

    /**
     * 接入 Laravel 原生能力（CSRF / 路由名 / 校验错误）
     *
     * 全部带守卫：框架辅助函数或门面不存在时跳过，保证扩展包在独立环境下仍可渲染。
     */
    private function wireLaravelResolvers(): void
    {
        // CSRF：直接取 Laravel 的 csrf_token()，表单组件自动带 _token
        if (function_exists('csrf_token')) {
            XfAdmin::setCsrfResolver(static function (): string {
                $token = csrf_token();

                return is_string($token) ? $token : '';
            });
        }

        // 路由名：XfAdmin::assetRoute('@admin.dashboard') → route()
        if (function_exists('route')) {
            XfAdmin::setRouteResolver(static function (string $name) {
                try {
                    return route($name);
                } catch (\Throwable) {
                    return null;
                }
            });
        }

        // 校验错误：从 session 的 errors（MessageBag / array）读取字段错误
        if (function_exists('session') && function_exists('request') && $this->app->bound('request')) {
            XfAdmin::setValidationResolver(static function (string $field): array {
                try {
                    $errors = session('errors');
                    if (is_object($errors) && method_exists($errors, 'get')) {
                        $messages = $errors->get($field);
                    } elseif (is_array($errors)) {
                        $messages = $errors[$field] ?? [];
                    } else {
                        return [];
                    }

                    return array_values(array_filter(array_map(
                        static fn ($message): string => is_scalar($message) ? (string) $message : '',
                        is_array($messages) ? $messages : [$messages]
                    ), static fn (string $message): bool => $message !== ''));
                } catch (\Throwable) {
                    return [];
                }
            });
        }
    }

    /**
     * 注册可发布资产（assets 与 config）
     */
    private function registerPublishes(): void
    {
        $this->publishes([
            __DIR__.'/../../resources/assets' => public_path('zxf/xfadmin'),
        ], 'xfadmin-assets');

        $this->publishes([
            __DIR__.'/../../config/xfadmin.php' => config_path('xfadmin.php'),
        ], 'xfadmin-config');
    }

    /**
     * 资源自动托管路由：未发布时把 `assets_url` 前缀映射到包内 resources/assets
     *
     * 发布到 public 后由 Web 服务器直接服务，本路由不会命中；缺失文件自动回退。
     * 仅在本地前缀时注册（远程 CDN 前缀无需、也不能自托管）。
     * 路由层 + 控制器层双重限制扩展名白名单，杜绝 .php 等被当作资源输出。
     */
    private function registerAssetRoute(): void
    {
        $prefix = AssetController::prefix();
        if ($prefix !== '' && ! preg_match('#^https?://#', $prefix)) {
            Route::get($prefix.'/{path}', [AssetController::class, 'serve'])
                ->where('path', '(?i).*\.(css|js|mjs|map|json|svg|png|jpe?g|gif|ico|webp|avif|woff2?|ttf|eot|otf)$')
                ->name('xfadmin.assets');
        }
    }

    /**
     * 注册 Blade 指令
     */
    private function registerBladeDirectives(): void
    {
        Blade::directive('xfHead', fn () => '<?php echo \\zxf\\XfAdmin\\XfAdmin::head(); ?>');
        Blade::directive('xfScripts', fn () => '<?php echo \\zxf\\XfAdmin\\XfAdmin::scripts(); ?>');
        Blade::directive('xf', fn ($expression) => "<?php echo \\zxf\\XfAdmin\\XfAdmin::component({$expression}); ?>");

        // @xfToasts —— 把 session 闪烁消息 + 校验错误渲染为 Toast（无消息时输出空串）
        Blade::directive('xfToasts', fn () => '<?php echo \\zxf\\XfAdmin\\Laravel\\BladeHelpers::toasts(); ?>');
        // @xfError('email') —— 输出单个字段的校验错误（已转义）
        Blade::directive('xfError', fn ($expression) => "<?php echo \\zxf\\XfAdmin\\Laravel\\BladeHelpers::error({$expression}); ?>");
        // @xfOld('email', '默认值') —— 读取 old 输入（已转义）
        Blade::directive('xfOld', fn ($expression) => "<?php echo \\zxf\\XfAdmin\\Laravel\\BladeHelpers::old({$expression}); ?>");
    }

    /**
     * Octane / Swoole 常驻内存安全：请求结束后重置资源收集状态，避免跨请求累积污染
     */
    private function registerOctaneReset(): void
    {
        if (method_exists($this->app, 'terminating')) {
            $this->app->terminating(fn () => Assets::reset());
        }
    }

    /**
     * 将 zxf/xfadmin 版本信息注入 `php artisan about` 输出
     */
    private function registerAboutCommand(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }
        try {
            AboutCommand::add('Extend', [
                'zxf/xfadmin' => static function (): string {
                    if (class_exists(InstalledVersions::class)) {
                        $version = InstalledVersions::getPrettyVersion('zxf/xfadmin');
                        if (is_string($version) && $version !== '') {
                            return $version;
                        }
                    }

                    return XfAdmin::VERSION;
                },
            ]);
        } catch (\Throwable) {
            // AboutCommand 在某些自定义 Console 环境下可能尚未初始化，忽略即可（非致命）
        }
    }
}
