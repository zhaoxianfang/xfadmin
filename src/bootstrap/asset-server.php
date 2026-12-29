<?php

declare(strict_types=1);

/**
 * XfAdmin 静态资源早期直通（由 src/helpers.php 在 Composer 自动加载阶段引入）
 *
 * 解决的问题：生产环境若存在过期的 route:cache / package discovery 缓存，
 * ServiceProvider 注册的 xfadmin.assets 路由可能未进入路由表，导致
 * /zxf/xfadmin/* 全部返回 404 HTML，浏览器报
 * "Refused to apply style / execute script (MIME type text/html)"。
 *
 * 本脚本在 vendor/autoload.php 加载时即执行，早于 Laravel 路由与缓存分发，
 * 直接从本包 resources/assets 输出静态文件；既不依赖路由缓存，也不要求
 * 把资源复制到 public/zxf/xfadmin。
 *
 * 仅在 Web SAPI 下生效；CLI / Octane / 单元测试完全不受影响。
 */
(static function (): void {
    if (! in_array(PHP_SAPI, ['fpm-fcgi', 'apache2handler', 'cli-server', 'cgi-fcgi', 'litespeed'], true)) {
        return;
    }
    if (defined('XFADMIN_SKIP_EARLY_ASSETS') && XFADMIN_SKIP_EARLY_ASSETS) {
        return;
    }

    // 资源前缀：环境变量 > 宿主 config/xfadmin.php > 包内默认值。
    // 此时 Laravel 容器尚未启动，直接读取纯数组配置，不触发任何框架代码。
    $prefix = getenv('XFADMIN_ASSETS_URL');
    if (! is_string($prefix) || $prefix === '') {
        $appRoot = dirname(dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
        $hostConfig = $appRoot !== '' && $appRoot !== '.' ? $appRoot.'/config/xfadmin.php' : '';
        $packageConfig = __DIR__.'/../../config/xfadmin.php';
        $configFile = $hostConfig !== '' && is_file($hostConfig) ? $hostConfig : $packageConfig;
        try {
            $config = is_file($configFile) ? (require $configFile) : [];
            $prefix = is_array($config) && isset($config['assets_url']) ? (string) $config['assets_url'] : '/zxf/xfadmin';
        } catch (\Throwable) {
            $prefix = '/zxf/xfadmin';
        }
    }
    if ($prefix === '' || preg_match('#^https?://#', $prefix) === 1) {
        return; // CDN 模式由外部服务，不介入
    }
    $prefix = '/'.trim($prefix, '/');

    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $pathOnly = explode('?', $requestUri, 2)[0];
    // 兼容子目录部署：剥离入口脚本所在目录前缀后再匹配资源前缀
    $scriptDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    if ($scriptDir !== '' && str_starts_with($pathOnly, $scriptDir.'/')) {
        $pathOnly = substr($pathOnly, strlen($scriptDir));
    }
    if (! str_starts_with($pathOnly, $prefix.'/')) {
        return;
    }

    $relative = rawurldecode(substr($pathOnly, strlen($prefix) + 1));
    if ($relative === '' || str_contains($relative, '..') || str_contains($relative, '\\') || str_contains($relative, "\0")) {
        return;
    }

    $mimeTypes = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'mjs' => 'text/javascript; charset=utf-8',
        'map' => 'application/json',
        'json' => 'application/json',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'eot' => 'application/vnd.ms-fontobject',
        'otf' => 'font/otf',
    ];

    $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
    if (! isset($mimeTypes[$extension])) {
        return;
    }

    $assetRoot = realpath(__DIR__.'/../../resources/assets');
    $assetFile = $assetRoot === false ? false : realpath($assetRoot.'/'.$relative);
    $headers = [
        'X-Content-Type-Options' => 'nosniff',
        'X-XfAdmin-Asset' => 'hit-early',
    ];

    if ($assetRoot === false
        || $assetFile === false
        || ! str_starts_with($assetFile, $assetRoot.DIRECTORY_SEPARATOR)
        || ! is_file($assetFile)
        || ! is_readable($assetFile)
    ) {
        // 资源缺失返回纯文本 404，避免 HTML 错误页触发严格 MIME 检查报错
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        foreach ($headers as $name => $value) {
            header($name.': '.$value);
        }
        header('X-XfAdmin-Asset: miss');
        echo 'XfAdmin asset not found: '.$relative;
        exit;
    }

    $etag = md5($assetFile.':'.filemtime($assetFile));
    $headers['Content-Type'] = $mimeTypes[$extension];
    $headers['Cache-Control'] = 'public, max-age=31536000';
    $headers['Expires'] = gmdate('D, d M Y H:i:s \G\M\T', time() + 31536000);
    $headers['ETag'] = $etag;

    foreach ($headers as $name => $value) {
        header($name.': '.$value);
    }

    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }

    readfile($assetFile);
    exit;
})();
