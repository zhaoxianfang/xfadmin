<?php

declare(strict_types=1);

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\XfAdmin;

// 早期静态资源直通：早于 Laravel 路由分发，绕过过期 route:cache / 未发布 public 导致的 404 HTML
require_once __DIR__.'/bootstrap/asset-server.php';

if (! function_exists('xf_admin')) {
    /**
     * 创建 XfAdmin 组件
     *
     * xf_admin('card', ['title' => '标题'])   => Component
     * xf_admin()                              => XfAdmin::class（用于静态调用）
     */
    function xf_admin(?string $component = null, array $options = []): Component|string
    {
        if ($component === null) {
            return XfAdmin::class;
        }

        return XfAdmin::component($component, $options);
    }
}

if (! function_exists('xf_asset')) {
    /** XfAdmin 资源 URL */
    function xf_asset(string $path): string
    {
        return XfAdmin::asset($path);
    }
}

if (! function_exists('xf_head')) {
    /** <head> 内输出 CSS/主题配置 */
    function xf_head(): string
    {
        return XfAdmin::head();
    }
}

if (! function_exists('xf_scripts')) {
    /** </body> 前输出 JS */
    function xf_scripts(): string
    {
        return XfAdmin::scripts();
    }
}
