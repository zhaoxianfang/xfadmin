<?php

declare(strict_types=1);

namespace zxf\XfAdmin\ThinkPHP;

use think\Service as BaseService;
use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\XfAdmin;

/**
 * ThinkPHP 8+ 服务
 *
 * composer require zxf/xfadmin 后自动注册（extra.think.services）。
 * 发布静态资源：php think xfadmin:publish
 */
class Service extends BaseService
{
    /**
     * register（public实例方法）
     *
     * @return void result
     */
    public function register(): void
    {
        $this->app->bind('xfadmin', XfAdmin::class);

        // 注册全局助手函数 xfadmin()，与 Laravel 门面 XfAdmin:: 平行
        if (! function_exists('xfadmin')) {
            /**
             * XfAdmin 全局助手
             *
             * xfadmin('card', ['title' => '标题'])  => Component
             * xfadmin()                             => XfAdmin::class（用于静态调用）
             */
            function xfadmin(?string $component = null, array $options = []): Component|string
            {
                if ($component === null) {
                    return XfAdmin::class;
                }

                return XfAdmin::component($component, $options);
            }
        }
    }

    /**
     * boot（public实例方法）
     *
     * @return void result
     */
    public function boot(): void
    {
        // 读取 config/xfadmin.php（ThinkPHP 会将 extra.think.config 复制到应用 config）
        $config = [];
        if (function_exists('config')) {
            $config = (array) config('xfadmin');
        }
        if ($config === []) {
            $config = require __DIR__.'/../../config/xfadmin.php';
        }
        XfAdmin::config($config);

        // 接入 ThinkPHP 原生能力（带守卫，独立环境安全降级）：
        // CSRF 令牌直接取 request()->token()；校验错误取 session('errors')（ThinkPHP validate 失败后写入）
        if (function_exists('request')) {
            XfAdmin::setCsrfResolver(static function (): string {
                try {
                    $token = request()->token();

                    return is_string($token) ? $token : '';
                } catch (\Throwable) {
                    return '';
                }
            });

            XfAdmin::setValidationResolver(static function (string $field): array {
                try {
                    $errors = session('errors');
                    if (is_array($errors) && isset($errors[$field])) {
                        $messages = (array) $errors[$field];

                        return array_values(array_filter(
                            array_map(static fn ($message): string => is_scalar($message) ? (string) $message : '', $messages),
                            static fn (string $message): bool => $message !== ''
                        ));
                    }
                } catch (\Throwable) {
                    // 忽略：无 session/错误袋时返回空
                }

                return [];
            });
        }

        $this->commands([
            PublishCommand::class,
        ]);
    }
}
