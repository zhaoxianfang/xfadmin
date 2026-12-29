<?php

declare(strict_types=1);

/**
 * 运行时契约防漂移检查
 *
 * 校验 PHP 与前端 JS 之间最容易漂移、且直接关系生产可用性的约定：
 *  1. XFAdmin.version 与 XfAdmin::VERSION 严格一致（避免版本缓存/排查误判）
 *  2. 开启 CSP nonce 时，head()/scripts() 输出的每一个 <script> 与 <link> 都携带 nonce
 *  3. 文档中声明的 xf:filter-custom / xf:custom-change 事件在 JS 中真实存在
 *  4. 动态资源加载失败后清理缓存（支持重试）
 *
 * 用法：php tools/check_runtime_contract.php
 */

require __DIR__.'/../vendor/autoload.php';

use zxf\XfAdmin\Assets\Assets;
use zxf\XfAdmin\XfAdmin;

$errors = [];
$check = static function (bool $ok, string $message) use (&$errors): void {
    if (! $ok) {
        $errors[] = $message;
    }
};

$js = (string) file_get_contents(__DIR__.'/../resources/assets/js/xfadmin.js');

// 1) 版本一致性
$check(
    (bool) preg_match("/version:\s*'([0-9]+\.[0-9]+\.[0-9]+)'/", $js, $versionMatch)
    && ($versionMatch[1] ?? '') === XfAdmin::VERSION,
    'XFAdmin.version 与 XfAdmin::VERSION 不一致（JS: '.($versionMatch[1] ?? '未找到').' / PHP: '.XfAdmin::VERSION.'）'
);

// 2) 严格 CSP：所有外链与内联标签均须携带 nonce
$assets = Assets::instance();
$assets->reset();
$assets->setNonce('AbC123+/=');
$assets->plugin('datatables');
$assets->inlineJs('console.log(1);', 'contract-js');
$assets->inlineCss('.contract{color:red}', 'contract-css');
$head = $assets->head();
$scripts = $assets->scripts();
// head() 之后注册新插件，覆盖 scripts() 兜底补输出路径
$assets->plugin('echarts');
$scripts .= $assets->scripts();

foreach (['head' => $head, 'scripts' => $scripts] as $section => $html) {
    preg_match_all('/<(script|link)\b[^>]*>/i', $html, $tags);
    foreach ($tags[0] as $tag) {
        $check(str_contains($tag, 'nonce="AbC123+/="'), "CSP nonce 缺失（{$section}）：{$tag}");
    }
}
$assets->setNonce(null);
$assets->reset();

// 3) 文档事件契约
$check(str_contains($js, "'xf:filter-custom'"), 'JS 未派发文档声明的 xf:filter-custom 事件');
$check(str_contains($js, "'xf:custom-change'"), 'JS 未监听文档声明的 xf:custom-change 事件');

// 4) 动态资源加载失败重试
$check(str_contains($js, 'delete XFAdmin._loaded[key]'), 'loadStyle/loadScript 失败后未清理缓存（无法重试）');

if ($errors !== []) {
    echo "运行时契约检查失败（".count($errors)." 项）：\n";
    foreach ($errors as $error) {
        echo '  - '.$error."\n";
    }
    exit(1);
}

echo '运行时契约检查通过：版本 '.XfAdmin::VERSION.' / CSP 外链与内联 nonce 全量覆盖 / 过滤事件与加载重试契约一致 ✔'."\n";
exit(0);
