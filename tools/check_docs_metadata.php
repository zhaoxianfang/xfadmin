<?php

/**
 * 文档元数据一致性检查器
 *
 * 校验 README / docs 中的版本号、组件别名数、组件类数以及门面 @method 注解
 * 与代码注册表现状是否一致，避免文档随版本迭代漂移。
 *
 * 用法：php tools/check_docs_metadata.php
 * 退出码：0 = 全部一致；1 = 存在不一致
 */

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use zxf\XfAdmin\XfAdmin;

$root = dirname(__DIR__);
$version = XfAdmin::VERSION;
$aliases = count(XfAdmin::componentList());
$classes = count(array_unique(array_values(XfAdmin::componentList())));

$errors = [];

// 1) 版本号一致性：README 与核心文档不应残留旧版本字符串
$docFiles = array_merge([$root.'/README.md'], glob($root.'/docs/*.md'), glob($root.'/docs/*/*.md'));
foreach ($docFiles as $file) {
    $text = (string) file_get_contents($file);
    // 幂等示例中的输入旧版本（?v=1.0.0）属于刻意演示，不算过时声明
    $text = preg_replace('/\?v=1\.0\.\d+/', '', $text);
    if (preg_match_all('/1\.0\.(\d+)/', $text, $m)) {
        foreach (array_unique($m[1]) as $minor) {
            if ('1.0.'.$minor !== $version) {
                $errors[] = str_replace($root.'/', '', $file).' 残留旧版本号 1.0.'.$minor.'（当前 '.$version.'）';
            }
        }
    }
}

// 2) README 头部与组件总览计数一致性
$readme = (string) file_get_contents($root.'/README.md');
$overview = (string) file_get_contents($root.'/docs/03-component-reference/00-overview.md');
foreach ([$readme, $overview] as $label => $text) {
    $name = $label === 0 ? 'README.md' : 'docs/03-component-reference/00-overview.md';
    $plain = str_replace('**', '', $text);
    if (! str_contains($plain, $classes.' 个组件类') || ! str_contains($plain, $aliases.' 个注册别名')) {
        $errors[] = $name.' 未同步当前组件统计（应为 '.$classes.' 个组件类 / '.$aliases.' 个注册别名）';
    }
}

// 3) 门面 @method 注解覆盖全部注册别名
$facade = (string) file_get_contents($root.'/src/XfAdmin.php');
preg_match_all('/@method static [^\s]+ ([a-zA-Z0-9_]+)\(/', $facade, $m);
$annotated = array_unique($m[1]);
$missing = array_diff(array_keys(XfAdmin::componentList()), $annotated);
if ($missing !== []) {
    $errors[] = 'XfAdmin.php 缺少 @method 注解: '.implode(', ', $missing);
}

echo '文档元数据检查：版本 '.$version.' / '.$classes.' 个组件类 / '.$aliases.' 个别名 / '.count($annotated).' 条 @method'."\n";
if ($errors !== []) {
    echo '不一致：'.count($errors)." 项\n";
    foreach ($errors as $error) {
        echo '  ✘ '.$error."\n";
    }
    exit(1);
}
echo "全部一致 ✔\n";
exit(0);
