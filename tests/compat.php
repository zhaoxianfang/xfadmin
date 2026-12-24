<?php

declare(strict_types=1);

/**
 * XfAdmin 兼容性与新架构验证（离线可跑）
 *
 *   php tests/compat.php
 *
 * 覆盖三块：
 *  A. PHP 8.2 ~ 8.6 兼容性
 *     - 源码级扫描：已废弃/已移除函数、${} 插值、隐式可空参数（PHP 8.4+ 弃用）
 *     - 运行级断言：E_ALL 下渲染全部组件，零 Deprecated/Warning/Notice
 *     - 动态属性：PHP 8.2+ 起对未声明属性写入会发 Deprecated，由上面的运行级断言兜住
 *  B. 新架构能力（对标 Filament / Backpack）
 *     - Fluent API：链式 setter/getter、未知键明确报错、通用键 col/hidden
 *     - HasSchema：stack 嵌套、闭包/数组配置/HTML 字符串混排、具名插槽
 *     - Column：Fluent 列对象接入 Table（th scope、徽章、金额、日期、图片、操作列）
 *     - Action：GET/POST、confirm、authorize 不通过时隐藏
 *     - 表单校验联动：error 显式 + 宿主解析器自动回显（is-invalid/aria-invalid/d-block）
 *     - CSP nonce：设置后 head/scripts 全部 script/style 携带 nonce，未设置时零输出
 *  C. 一致性
 *     - 新组件/别名均已注册、可实例化、可渲染
 *
 * 退出码：0 = 全部通过；1 = 存在失败。
 */
spl_autoload_register(function ($class) {
    if (str_starts_with($class, 'zxf\\XfAdmin\\')) {
        $f = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('zxf\\XfAdmin\\'))).'.php';
        if (is_file($f)) {
            require $f;
        }
    }
});

use zxf\XfAdmin\Assets\Assets;
use zxf\XfAdmin\Components\Actions\Action;
use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Table\Columns\ActionColumn;
use zxf\XfAdmin\Components\Table\Columns\BadgeColumn;
use zxf\XfAdmin\Components\Table\Columns\DateColumn;
use zxf\XfAdmin\Components\Table\Columns\ImageColumn;
use zxf\XfAdmin\Components\Table\Columns\MoneyColumn;
use zxf\XfAdmin\Components\Table\Columns\AvatarColumn;
use zxf\XfAdmin\Components\Table\Columns\InputColumn;
use zxf\XfAdmin\Components\Table\Columns\LinkColumn;
use zxf\XfAdmin\Components\Table\Columns\ProgressColumn;
use zxf\XfAdmin\Components\Table\Columns\SelectColumn;
use zxf\XfAdmin\Components\Table\Columns\SwitchColumn;
use zxf\XfAdmin\Components\Table\Columns\TagsColumn;
use zxf\XfAdmin\Components\Table\Columns\TextColumn;
use zxf\XfAdmin\Components\Table\Columns\TextareaColumn;
use zxf\XfAdmin\XfAdmin;

$root = dirname(__DIR__);
$fail = 0;
$pass = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "  ✔ {$name}".PHP_EOL;

        return;
    }
    $fail++;
    echo "  ✘ {$name}".($detail !== '' ? "  → {$detail}" : '').PHP_EOL;
}

/** 递归收集源码文件 */
function phpFiles(string $dir): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
    sort($files);

    return $files;
}

echo PHP_EOL.'== A. PHP 8.2 ~ 8.6 兼容性 =='.PHP_EOL;

// A1. 运行环境版本
check('当前 PHP 版本 >= 8.2', PHP_VERSION_ID >= 80200, PHP_VERSION);
check(
    'composer 约束允许 PHP 8.6 安装（>=8.2 且无上界限制）',
    (static function () use ($root): bool {
        $json = json_decode((string) file_get_contents($root.'/composer.json'), true);
        $constraint = trim((string) ($json['require']['php'] ?? ''));

        // 允许 >=8.2 这类开放式约束（含 8.6），但禁止写上界（如 <8.6 / <9）
        return $constraint !== '' && preg_match('/^\s*>?=\s*8\.2/', $constraint) === 1 && ! preg_match('/<\s*9/', $constraint);
    })(),
    'composer.json require.php'
);

// A2. 源码级扫描：已废弃 / 已移除写法（8.6 前必须清零）
$deprecatedCalls = [
    'each(' => 'each() 已于 PHP 8.0 移除',
    'create_function' => 'create_function 已于 PHP 8.0 移除',
    'money_format' => 'money_format 已于 PHP 8.0 移除',
    'utf8_encode' => 'utf8_encode 自 PHP 8.2 起弃用',
    'utf8_decode' => 'utf8_decode 自 PHP 8.2 起弃用',
    'strftime(' => 'strftime 自 PHP 8.1 起弃用',
    'gmstrftime' => 'gmstrftime 自 PHP 8.1 起弃用',
    'get_magic_quotes_gpc' => 'get_magic_quotes_gpc 已移除',
    'mysql_query' => 'mysql_* 已于 PHP 7 移除（应使用 PDO）',
    'mhash' => 'mhash 自 PHP 8.4 起弃用（应使用 hash）',
];
$files = phpFiles($root.'/src');
check('扫描到源码文件', count($files) > 200, (string) count($files));
foreach ($deprecatedCalls as $needle => $reason) {
    $hits = [];
    foreach ($files as $file) {
        $content = (string) file_get_contents($file);
        // 排除注释与文档中的说明性文字：仅匹配非注释行的真实调用
        foreach (explode("\n", $content) as $no => $line) {
            $trimmed = ltrim($line);
            if (str_starts_with($trimmed, '*') || str_starts_with($trimmed, '//') || str_starts_with($trimmed, '#')) {
                continue;
            }
            if (str_contains($line, $needle)) {
                $hits[] = basename($file).':'.($no + 1);
            }
        }
    }
    check('无 ' . $reason, $hits === [], implode(', ', array_slice($hits, 0, 5)));
}

// A3. ${} 字符串插值与隐式可空参数（PHP 8.4+ 弃用，8.6 前必须清零）
$interpolationHits = [];
$implicitNullableHits = [];
foreach ($files as $file) {
    $content = (string) file_get_contents($file);
    // ① ${} 插值：用分词器精确识别 T_DOLLAR_OPEN_CURLY_BRACES，
    //    避免把 JS 模板字符串（如 TextDiff 里的 `${esc(h1)}`，位于单引号 PHP 串内）误判
    foreach (token_get_all($content) as $token) {
        if (is_array($token) && $token[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
            $interpolationHits[] = basename($file).':'.$token[2];

            break;
        }
    }
    // ② 隐式可空参数：仅当类型不是 ?type / union 且不含 mixed/null / 联合空类型时才算违规
    //    （mixed 本身已包含 null，写成 "mixed $x = null" 是显式可空，不应误判）
    if (preg_match_all('/(?:^|[(,]\s*)[?|\\\\A-Za-z_][\w\\\\|?]*\s+[&]?\$[A-Za-z_][A-Za-z0-9_]*\s*=\s*null/m', $content, $m, PREG_SET_ORDER) > 0) {
        foreach ($m as $match) {
            $declaration = trim($match[0]);
            // 提取类型部分（$ 之前）
            $type = trim(substr($declaration, 0, (int) strpos($declaration, '$')));
            $type = ltrim($type, '(, ');
            if ($type === '') {
                continue;
            }
            $isExplicit = str_starts_with($type, '?')
                || str_contains($type, 'null')
                || str_contains($type, 'mixed')
                || (str_contains($type, '|') && str_contains($type, 'null'));
            if (! $isExplicit) {
                $implicitNullableHits[] = basename($file).' → '.$type;
            }
        }
    }
}
check('无 PHP ${} 字符串插值', $interpolationHits === [], implode(', ', $interpolationHits));
check('无隐式可空参数（需显式 ?type 或 null 联合类型）', $implicitNullableHits === [], implode(', ', array_slice($implicitNullableHits, 0, 6)));

// A4. 运行级：E_ALL 下渲染全部组件，零 Deprecated/Warning/Notice
$diagnostics = [];
set_error_handler(static function (int $no, string $message, string $file, int $line) use (&$diagnostics): bool {
    $diagnostics[] = '['.$no.'] '.$message.' @ '.basename($file).':'.$line;

    return true;
});
Assets::reset();
$renderFailures = [];
foreach (XfAdmin::componentList() as $alias => $class) {
    try {
        $instance = XfAdmin::component($alias, []);
        $html = $instance->render();
        if (! is_string($html)) {
            $renderFailures[] = $alias.' 返回非字符串';
        }
    } catch (Throwable $exception) {
        $renderFailures[] = $alias.' → '.get_class($exception).': '.$exception->getMessage();
    }
}
restore_error_handler();
check('全部组件在 E_ALL 下渲染无 PHP 告警/弃用', $diagnostics === [], implode(' | ', array_slice($diagnostics, 0, 6)));
check('全部组件均可实例化并渲染', $renderFailures === [], implode(' | ', array_slice($renderFailures, 0, 6)));
check('组件注册表规模 >= 240 别名', count(XfAdmin::componentList()) >= 240, (string) count(XfAdmin::componentList()));

echo PHP_EOL.'== B. 新架构能力（Fluent / Schema / Column / Action） =='.PHP_EOL;

Assets::reset();

// B1. Fluent API
$card = XfAdmin::card()->title('链式标题')->body('链式内容');
check('Fluent setter 生效（title/body）', str_contains($card->render(), '链式标题'));
check('Fluent getter 生效', $card->title === '链式标题');
check('通用键 col 生效（响应式栅格包裹）', str_contains((string) XfAdmin::card()->title('x')->col(6), 'col-md-6'));
check('通用键 hidden 生效（不渲染）', (string) XfAdmin::card()->title('x')->hidden() === '');
check('$this 链式返回', $card->addClass('mb-2')->render() !== '');
$badKey = null;
try {
    XfAdmin::card()->notExistsKey('x');
} catch (BadMethodCallException $exception) {
    $badKey = $exception->getMessage();
}
check('未知链式键明确报错（不静默失效）', is_string($badKey) && str_contains($badKey, 'notExistsKey'));

// B2. HasSchema / Stack 组合能力
$stack = XfAdmin::stack()
    ->direction('row')->gap('gap-2')
    ->add(XfAdmin::card(['title' => 'A', 'body' => 'a']))
    ->add(['component' => 'badge', 'options' => ['text' => 'B']])
    ->add(static fn (): string => '<span id="closure-child">C</span>')
    ->add('<span id="raw-child">D</span>');
$stackHtml = $stack->render();
check('Stack 渲染横向容器与间距', str_contains($stackHtml, 'd-flex flex-row') && str_contains($stackHtml, 'gap-2'));
check('Stack 支持组件实例子项', str_contains($stackHtml, 'A'));
check('Stack 支持 component 数组配置子项', str_contains($stackHtml, 'B'));
check('Stack 支持闭包子项（惰性求值）', str_contains($stackHtml, 'closure-child'));
check('Stack 支持 HTML 字符串子项', str_contains($stackHtml, 'raw-child'));
check('Stack children 计数正确', count($stack->children()) === 4, (string) count($stack->children()));

$form = XfAdmin::form(['action' => '/save'])
    ->add(XfAdmin::input(['name' => 'username', 'label' => '用户名']))
    ->slot('footer', XfAdmin::button(['text' => '保存', 'type' => 'submit']));
$formHtml = $form->render();
check('Form 通过 ->add() 组装字段', str_contains($formHtml, 'name="username"'));
check('Form 具名插槽可读取', $form->hasSlot('footer') && str_contains((string) $form->getSlot('footer'), '保存'));
check('Form 表单标签配平', substr_count($formHtml, '<form') === 1 && substr_count($formHtml, '</form>') === 1);

// B3. Column 抽象接入（静态表格 + DataTable 继承同源）
$rows = [
    ['id' => 1, 'name' => '张三', 'status' => 1, 'amount' => 1234.5, 'created_at' => '2026-01-02 03:04:05', 'enabled' => 1, 'avatar' => 'images/users/user-1.jpg'],
    ['id' => 2, 'name' => '李四', 'status' => 0, 'amount' => -20, 'created_at' => '', 'enabled' => 0, 'avatar' => 'javascript:alert(1)'],
];
Assets::reset();
$tableHtml = XfAdmin::table([
    'data' => $rows,
    'columns' => [
        TextColumn::make('name')->label('姓名')->sortable(),
        BadgeColumn::make('status')->label('状态')->colors(['1' => 'success', '0' => 'danger'])->labels(['1' => '启用', '0' => '禁用']),
        MoneyColumn::make('amount')->label('金额')->colored(),
        DateColumn::make('created_at')->label('创建时间')->formatDate('Y-m-d'),
        ImageColumn::make('avatar')->label('头像')->size(32)->circular(),
        'id' => ['label' => 'ID'],   // 旧数组写法与新列对象混排
    ],
])->render();
check('Column：表头带 scope=col（a11y）', substr_count($tableHtml, 'scope="col"') === 6, (string) substr_count($tableHtml, 'scope="col"'));
check('Column：TextColumn 标签输出', str_contains($tableHtml, '姓名'));
check('Column：BadgeColumn 渲染语义徽章', str_contains($tableHtml, 'badge text-bg-success') && str_contains($tableHtml, '启用'));
check('Column：MoneyColumn 千分位 + 负数语义色', str_contains($tableHtml, '1,234.50') && str_contains($tableHtml, 'text-danger'));
check('Column：DateColumn 空值占位', str_contains($tableHtml, 'text-muted'));
check('Column：ImageColumn 危险协议被拦截', ! str_contains($tableHtml, 'javascript:alert'));
check('Column：旧数组列写法仍生效', str_contains($tableHtml, '>ID<'));

// DataTable 复用同一 columns() 归一化（继承自 Table）
Assets::reset();
$dataTable = XfAdmin::dataTable([
    'data' => $rows,
    'columns' => [
        TextColumn::make('name')->label('姓名')->sortable(),
        ActionColumn::make('op')->label('操作')->actions([
            ['text' => '编辑', 'href' => '/users/{id}/edit'],
            ['text' => '删除', 'url' => '/users/{id}', 'method' => 'DELETE', 'confirm' => '确认删除？'],
        ]),
    ],
]);
$dataTableHtml = $dataTable->render();
check('DataTable：Column 对象被正确序列化为前端列配置', str_contains($dataTableHtml, 'data-xf="datatable"') && str_contains($dataTableHtml, 'data-xf-config'));
check('DataTable：ActionColumn 输出行操作渲染器', str_contains($dataTableHtml, 'actions'));

// B4. Action 抽象
$getAction = Action::make('编辑')->icon('ti ti-edit')->variant('soft-primary')->url('/users/1/edit');
$getHtml = $getAction->render();
check('Action：GET 渲染为链接按钮', str_contains($getHtml, '<a') && str_contains($getHtml, 'href="/users/1/edit"'));
check('Action：图标为装饰性（aria-hidden）', str_contains($getHtml, 'aria-hidden="true"'));
$postHtml = Action::make('删除')->variant('soft-danger')->post('/users/1', '确认删除？')->render();
check('Action：POST 渲染为行操作按钮', str_contains($postHtml, 'data-xf-row-action') && str_contains($postHtml, 'data-method="POST"'));
check('Action：confirm 文案进入 data 属性', str_contains($postHtml, 'data-confirm="确认删除？"'));
check('Action：authorize 不通过时整体隐藏', Action::make('危险操作')->authorize(static fn (): bool => false)->render() === '');
check('Action：visible=false 时整体隐藏', Action::make('隐藏操作')->visible(false)->render() === '');
check('ActionBar 支持 Action 实例', str_contains(XfAdmin::actionBar(['items' => [Action::make('X')->url('/x')]])->render(), 'href="/x"'));

// B5. 表单校验联动（显式 error + 宿主解析器自动回显）
$input = XfAdmin::input(['name' => 'email', 'label' => '邮箱'])->error('邮箱格式不正确')->render();
check('Field：显式 error 触发 is-invalid', str_contains($input, 'is-invalid'));
check('Field：显式 error 输出 d-block 立即可见的错误文案', str_contains($input, 'invalid-feedback d-block') && str_contains($input, '邮箱格式不正确'));
check('Field：错误联动 aria-invalid + aria-describedby', str_contains($input, 'aria-invalid="true"'));
XfAdmin::setValidationResolver(static fn (string $field): array => $field === 'email' ? ['该邮箱已被注册'] : []);
$autoInput = XfAdmin::input(['name' => 'email', 'label' => '邮箱'])->render();
check('Field：宿主校验解析器自动回显（无需手工传 error）', str_contains($autoInput, '该邮箱已被注册') && str_contains($autoInput, 'is-invalid'));
$otherInput = XfAdmin::input(['name' => 'nickname', 'label' => '昵称'])->render();
check('Field：无错误字段不被着色', ! str_contains($otherInput, 'is-invalid'));
XfAdmin::setValidationResolver(static fn (string $field): array => []);
$explicitValid = XfAdmin::input(['name' => 'email', 'state' => 'valid'])->render();
check('Field：state=valid 优先于解析器（不误报）', ! str_contains($explicitValid, 'is-invalid') && str_contains($explicitValid, 'is-valid'));

// B6. CSP nonce
Assets::reset();
Assets::instance()->setNonce('abc123+/=');
Assets::instance()->inlineJs('console.log("nonce-test");', 'nonce-test');
Assets::instance()->inlineCss('.nonce-test{color:red}', 'nonce-css');
$head = Assets::instance()->head();
$scripts = Assets::instance()->scripts();
check('CSP：head 的 script 携带 nonce', str_contains($head, 'nonce="abc123+/="'));
check('CSP：内联 style 携带 nonce', str_contains($head, '<style nonce='));
check('CSP：内联 script 携带 nonce', str_contains($scripts, '<script nonce='));
Assets::instance()->setNonce('bad nonce" onload="x');
check('CSP：非法 nonce 被忽略（防属性注入）', Assets::instance()->nonce() === null);
Assets::reset();
check('CSP：未设置 nonce 时零输出（零行为变化）', ! str_contains(Assets::instance()->head(), 'nonce='));

echo PHP_EOL.'== C. 一致性与回归 =='.PHP_EOL;

// C1. 新别名注册与可渲染
foreach (['stack', 'group'] as $alias) {
    check('新别名已注册：'.$alias, XfAdmin::has($alias) && (string) XfAdmin::component($alias) === '');
}
check('XfAdmin::action() 工厂可用', XfAdmin::action('A')->render() !== '');

// C1.1 单元格表单元素列：渲染正确 + 行内编辑接线 + 安全边界
$cellRows = [[
    'id' => 7, 'name' => '张三', 'status' => '1', 'memo' => '备注',
    'tags' => 'php,laravel', 'progress' => 72, 'site' => 'https://example.com',
    'avatar' => '/img/a.png', 'danger' => 'javascript:alert(1)',
]];
$cellHtml = XfAdmin::table([
    'data' => $cellRows,
    'columns' => [
        InputColumn::make('name')->placeholder('姓名'),
        SelectColumn::make('status')->options(['1' => '启用', '0' => '停用']),
        SwitchColumn::make('status')->endpoint('/admin/users/{id}'),
        TextareaColumn::make('memo')->rows(2),
        LinkColumn::make('site')->text('访问')->external(),
        TagsColumn::make('tags'),
        ProgressColumn::make('progress'),
        AvatarColumn::make('name'),
    ],
])->render();
check('单元格输入框渲染', str_contains($cellHtml, 'form-control'));
check('单元格下拉渲染', str_contains($cellHtml, 'form-select'));
check('单元格开关渲染 + 行内提交接线', str_contains($cellHtml, 'xf-cell-switch') && str_contains($cellHtml, 'data-xf-url="/admin/users/7"'));
check('单元格多行文本渲染', str_contains($cellHtml, '<textarea'));
check('单元格链接渲染 + 新窗口断 opener', str_contains($cellHtml, 'href="https://example.com"') && str_contains($cellHtml, 'rel="noopener noreferrer"'));
check('单元格标签渲染', str_contains($cellHtml, 'badge bg-primary-subtle'));
check('单元格进度条渲染', str_contains($cellHtml, 'progress-bar'));
check('单元格头像渲染（非图片值走首字占位）', str_contains($cellHtml, 'xf-cell-avatar'));
// 危险协议必须被白名单拦截（javascript: 不得进入 href，且回退为 #）
$dangerHtml = XfAdmin::table(['data' => $cellRows, 'columns' => [LinkColumn::make('danger')]])->render();
check('链接列拦截 javascript: 伪协议', ! str_contains($dangerHtml, 'href="javascript:') && str_contains($dangerHtml, 'href="#"'));
// 布尔型链式键无参即启用（->external() 不应被当作取值而返回 false）
check('列链式布尔键无参即启用', (static function (): bool {
    $col = LinkColumn::make('site')->text('访问')->external();
    $config = $col->toArray();

    return is_array($config) && ($config['cell'] ?? null) instanceof Closure;
})());

// C1.2 表格密度：三档类名与内边距变量来源一致
$densityHtml = XfAdmin::table(['data' => $cellRows, 'columns' => [TextColumn::make('name')], 'density' => 'compact'])->render();
check('静态表格紧凑密度类', str_contains($densityHtml, 'xf-table-compact'));
check('数据表格默认密度不加附加类', ! str_contains(XfAdmin::dataTable(['data' => $cellRows, 'columns' => [TextColumn::make('name')]])->render(), 'xf-dt-comfortable'));
check('数据表格舒适密度类', str_contains(XfAdmin::dataTable(['data' => $cellRows, 'columns' => [TextColumn::make('name')], 'density' => 'comfortable'])->render(), 'xf-dt-comfortable'));
$cssSource = (string) file_get_contents($root.'/resources/assets/css/xfadmin.css');
check('单元格内边距由 CSS 变量驱动', str_contains($cssSource, '--xf-cell-pad-y') && str_contains($cssSource, 'padding: var(--xf-cell-pad-y) var(--xf-cell-pad-x)'));
check('表头标题层不再叠加右内边距', str_contains($cssSource, '.dt-column-title { padding-right: 0; }'));
check('版本号已升为 1.0.6', XfAdmin::VERSION === '1.0.6' && XfAdmin::version() === '1.0.6');
check('config 版本与常量同步', (static function () use ($root): bool {
    $config = (static function (string $path): array {
        return (array) require $path;
    })($root.'/config/xfadmin.php');

    return ($config['version'] ?? '') === XfAdmin::VERSION;
})(), 'config/xfadmin.php version');

// C2. 组件独立性：同一实例多次渲染、多个实例互不干扰
Assets::reset();
$instance = XfAdmin::stack(['children' => [XfAdmin::badge(['text' => '一次'])]]);
$first = $instance->render();
$second = $instance->render();
check('同一容器实例可重复渲染', $first !== '' && $second !== '');
$s1 = XfAdmin::stack(['children' => [XfAdmin::alert(['text' => 'A'])]])->render();
$s2 = XfAdmin::stack(['children' => [XfAdmin::alert(['text' => 'B'])]])->render();
check('多个容器实例相互独立', str_contains($s1, 'A') && str_contains($s2, 'B'));

// C3. 全套渲染后资源去重仍然成立（Page 渲染完成即输出并重置资源状态，故在整页 HTML 上断言）
Assets::reset();
$page = XfAdmin::page([
    'title' => '兼容性验证页',
    'content' => XfAdmin::stack([
        XfAdmin::card(['title' => '卡片', 'body' => XfAdmin::dataTable(['data' => $rows, 'columns' => [TextColumn::make('name')]])]),
    ]),
])->render();
check('整页渲染成功且资源只引用一次', substr_count($page, 'dataTables.min.js') === 1, (string) substr_count($page, 'dataTables.min.js'));
check('整页 HTML 标签配平（html/body）', substr_count($page, '<html') === 1 && substr_count($page, '</body>') === 1);

echo PHP_EOL;
if ($fail === 0) {
    echo 'ALL COMPAT PASSED（'.$pass.' 项）'.PHP_EOL;
    exit(0);
}
echo 'FAILED（'.$fail.' 项失败 / '.($pass + $fail).' 项）'.PHP_EOL;
exit(1);
