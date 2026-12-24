<?php

declare(strict_types=1);
/* 临时回归验证：资源去重 / 多实例 / 多页面隔离 */
spl_autoload_register(function ($class) {
    if (str_starts_with($class, 'zxf\\XfAdmin\\')) {
        $f = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('zxf\\XfAdmin\\'))).'.php';
        if (is_file($f)) {
            require $f;
        }
    }
});

use zxf\XfAdmin\Assets\Assets;
use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Form\FormValidation;
use zxf\XfAdmin\Components\Layout\ComingSoon;
use zxf\XfAdmin\Components\Layout\ErrorPage;
use zxf\XfAdmin\Components\Layout\Maintenance;
use zxf\XfAdmin\Laravel\BladeHelpers;
use zxf\XfAdmin\XfAdmin;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ✔ ' : '  ✘ ').$name.PHP_EOL;
    if (! $ok) {
        $fail++;
    }
}

/* 1. 同一插件被多个组件依赖 → 资源只输出一次 */
Assets::reset();
$c1 = (string) XfAdmin::apexChart(['type' => 'line', 'series' => [['name' => 'a', 'data' => [1, 2]]]]);
$c2 = (string) XfAdmin::apexChart(['type' => 'bar', 'series' => [['name' => 'b', 'data' => [3, 4]]]]);
$scripts = Assets::instance()->scripts();
check('apexcharts.min.js 只引用一次', substr_count($scripts, 'apexcharts.min.js') === 1);

/* 2. 同一组件实例渲染两次 → 内联初始化 JS 不重复 */
Assets::reset();
$g = XfAdmin::gallery(['items' => [['image' => 'a.jpg']]]);
$h1 = (string) $g;
$h2 = (string) $g;
$scripts = Assets::instance()->scripts();
check('同实例两次渲染 id 稳定', $h1 === $h2 || substr_count($scripts, 'GLightbox') <= 2);
preg_match('/id="(gallery-[^"]+)"/', $h1, $gm);
check('内联初始化脚本按 key 去重', isset($gm[1]) && substr_count($scripts, 'getElementById("'.$gm[1].'")') === 1);

/* 3. 相同代码两次注册（无 key）→ 只输出一次 */
Assets::reset();
Assets::instance()->inlineJs('console.log("dup-test");');
Assets::instance()->inlineJs('console.log("dup-test");');
$scripts = Assets::instance()->scripts();
check('无 key 相同内联 JS 去重', substr_count($scripts, 'dup-test') === 1);

/* 4. 同页多个 ProductDetails 实例 → tab id 不冲突 */
Assets::reset();
$pd = ['product' => ['name' => '测试商品', 'images' => ['a.jpg', 'b.jpg'], 'tabs' => [['title' => 'A', 'body' => 'a'], ['title' => 'B', 'body' => 'b']]]];
$p1 = (string) XfAdmin::productDetails($pd);
$p2 = (string) XfAdmin::productDetails($pd);
preg_match_all('/id="(xf-pdt[^"]+)"/', $p1.$p2, $m);
check('ProductDetails 多实例 tab id 唯一', count($m[1]) === 4 && count(array_unique($m[1])) === 4);
check('ProductDetails 画廊 data-pd-gallery 标记', str_contains($p1, 'data-pd-gallery'));

/* 5. ChatBox XSS：text 转义、html 保留 */
Assets::reset();
$chat = (string) XfAdmin::chatBox(['messages' => [
    ['from' => 'them', 'text' => '<script>alert(1)</script>'],
    ['from' => 'me', 'html' => '<b>rich</b>'],
]]);
check('ChatBox text 已转义', ! str_contains($chat, '<script>alert(1)') && str_contains($chat, '&lt;script&gt;'));
check('ChatBox html 字段保留富文本', str_contains($chat, '<b>rich</b>'));

/* 6. 多页面隔离：第一页的插件不泄漏到第二页 */
Assets::reset();
$page1 = (string) XfAdmin::page(['title' => 'P1', 'content' => XfAdmin::apexChart(['type' => 'line', 'series' => [['name' => 'x', 'data' => [1]]]])]);
$page2 = (string) XfAdmin::page(['title' => 'P2', 'content' => '<p>纯静态页</p>']);
check('Page1 含 apexcharts', str_contains($page1, 'apexcharts.min.js'));
check('Page2 不泄漏 Page1 的 apexcharts', ! str_contains($page2, 'apexcharts.min.js'));
check('Page2 基础资源完整', str_contains($page2, 'app.min.css') || str_contains($page2, 'xfadmin.css'));

/* 7. reset 保留 baseUrl / version */
Assets::instance()->setBaseUrl('/custom/base')->setVersion('9.9.9');
Assets::reset();
$url = Assets::instance()->url('css/xfadmin.css');
check('reset 后保留 baseUrl', str_contains($url, '/custom/base'));
check('reset 后保留 version', str_contains($url, '9.9.9'));

/* 8. Icon lucide 分支注册 lucide 插件 */
Assets::reset();
(string) XfAdmin::icon(['name' => 'settings', 'lib' => 'lucide']);
check('Icon(lucide) 注册 lucide.min.js', str_contains(Assets::instance()->scripts(), 'lucide.min.js'));
Assets::reset();
(string) XfAdmin::icon(['name' => 'home']);
check('Icon(tabler) 不加载 lucide', ! str_contains(Assets::instance()->scripts(), 'lucide.min.js'));

/* 9. 页面级混合压力：一个页面塞入多类组件，资源无重复 */
Assets::reset();
$content = '';
$content .= XfAdmin::dataTable(['columns' => ['a' => 'A'], 'data' => [['a' => 1]]]);
$content .= XfAdmin::dataTable(['columns' => ['b' => 'B'], 'data' => [['b' => 2]]]);
$content .= XfAdmin::echart(['options' => ['series' => []]]);
$content .= XfAdmin::echart(['options' => ['series' => []]]);
$content .= XfAdmin::select(['name' => 's1', 'options' => ['a' => 'A'], 'enhance' => 'choices']);
$content .= XfAdmin::select(['name' => 's2', 'options' => ['b' => 'B'], 'enhance' => 'choices']);
$big = (string) XfAdmin::page(['title' => 'Mixed', 'content' => $content]);
foreach (['dataTables.min.js', 'echarts.min.js', 'choices.min.js', 'xfadmin.js'] as $res) {
    check("混合页 {$res} 仅引用一次", substr_count($big, $res) === 1);
}

/* 10. XfAdmin::img() 静态图片解析：外链/data 原样、空返回空、相对路径走 images/ */
Assets::reset();
Assets::instance()->setBaseUrl('/zxf/xfadmin')->setVersion('1.0.0');
check('img() http 外链原样返回', XfAdmin::img('https://cdn.example.com/a.jpg') === 'https://cdn.example.com/a.jpg');
check('img() data URI 原样返回', str_starts_with(XfAdmin::img('data:image/png;base64,AAAA'), 'data:image/png'));
check('img() 空字符串返回透明 GIF', str_starts_with(XfAdmin::img(''), 'data:image/gif'));
check('img() 相对路径解析到 images/', str_contains(XfAdmin::img('users/user-1.jpg'), '/zxf/xfadmin/images/users/user-1.jpg'));
check('img() 首斜杠被归一', str_contains(XfAdmin::img('/users/user-1.jpg'), 'images/users/user-1.jpg'));
check('img() 与 Component::img 行为一致（外链）', str_contains((string) XfAdmin::avatar(['src' => 'https://x.com/a.png']), 'https://x.com/a.png'));

/* 11. demo 路由完整性：index.php 中 match 的每个 require 目标文件必须存在 */
$demoIndex = (string) file_get_contents(__DIR__.'/../demo/index.php');
preg_match_all("#require __DIR__\\s*\\.\\s*'(/pages/[^']+)'#", $demoIndex, $dm);
$missing = array_filter(array_unique($dm[1]), fn ($p) => ! is_file(__DIR__.'/../demo'.$p));
check('demo 路由引用的页面文件全部存在', $missing === [] && count($dm[1]) > 0);
/* 菜单 url 与路由覆盖：menu 中的本地 url（去掉 # 与外链）都能被 match 命中或落入 default 404 之外 */
preg_match_all("#'url' => '(/[a-z0-9]*)'#", $demoIndex, $um);
preg_match_all("#'([a-z0-9]+)'\\s*=> require#", $demoIndex, $rm);
$routes = array_merge($rm[1], ['home']);
$bad = array_filter(array_unique($um[1]), function ($u) use ($routes) {
    $r = trim($u, '/');
    $r = $r === '' ? 'home' : $r;

    return ! in_array($r, $routes, true);
});
check('demo 菜单链接全部有对应路由', $bad === []);

/* 12. CommentThread 头像：空头像不输出空 src img，改为首字母占位 */
Assets::reset();
$ct = (string) XfAdmin::commentThread(['items' => [
    ['user' => '张三', 'text' => 'hello', 'avatar' => ''],
    ['user' => '李四', 'text' => 'world', 'avatar' => 'users/user-1.jpg'],
]]);
check('CommentThread 空头像无空 src', ! str_contains($ct, 'src=""'));
check('CommentThread 空头像有首字母占位', str_contains($ct, '张'));
check('CommentThread 有头像走 images/ 解析', str_contains($ct, 'images/users/user-1.jpg'));

/* 13. Avatar 组件：输出对齐 INSPINIA 的 .avatar 包裹结构（尺寸类挂包裹元素，图片/文字均包裹） */
$avImg = (string) XfAdmin::avatar(['src' => 'users/user-1.jpg', 'size' => 'md']);
check('Avatar 图片：尺寸类挂在 .avatar 包裹元素', str_contains($avImg, 'class="avatar avatar-md"') && str_contains($avImg, 'class="img-fluid rounded-circle"'));
check('Avatar 图片：外链走 images/ 解析', str_contains($avImg, 'images/users/user-1.jpg'));
$avTxt = (string) XfAdmin::avatar(['text' => 'ZS', 'variant' => 'success', 'size' => 'lg']);
check('Avatar 文字：.avatar 包裹 + avatar-title 浅底', str_contains($avTxt, 'class="avatar avatar-lg"') && str_contains($avTxt, 'avatar-title bg-success-subtle text-success'));
check('Avatar 文字：输出大写缩写', str_contains($avTxt, '>ZS<'));
$avGrp = (string) XfAdmin::avatar(['group' => [['src' => 'users/user-1.jpg'], ['text' => '+5']]]);
check('Avatar 分组：外层 .avatar-group + 两个 .avatar 子项', str_starts_with($avGrp, '<div class="avatar-group"') && substr_count($avGrp, 'class="avatar avatar-') === 2);

/* 14. Gallery：对齐 INSPINIA misc-gallery.html 规范结构 */
Assets::reset();
$gal = (string) XfAdmin::gallery([
    'items' => [['src' => 'gallery/1.jpg', 'title' => 'A', 'group' => 'design'], ['src' => 'gallery/2.jpg', 'group' => 'photo']],
    'filter' => ['all' => '全部', 'design' => '设计', 'photo' => '摄影'],
    'masonry' => false,
]);
check('Gallery：卡片容器 + card-header 搜索/筛选', str_contains($gal, 'card-header') && str_contains($gal, 'app-search') && str_contains($gal, 'btn-ghost-primary'));
check('Gallery：badge-label 分类角标 + image-popup 灯箱 + card-img 图片', str_contains($gal, 'badge-label') && str_contains($gal, 'image-popup') && str_contains($gal, 'card-img rounded-2'));
check('Gallery：row-cols 响应式栅格 + data-group 筛选属性', str_contains($gal, 'row-cols') && str_contains($gal, 'data-group="design"'));

/* 15. Orders：对齐 INSPINIA ecommerce-orders.html 规范结构 + xftable 前端交互 */
Assets::reset();
$ord = (string) XfAdmin::orders(['orders' => [
    ['id' => '#WB1', 'customer' => '张三', 'avatar' => 'users/user-1.jpg', 'date' => '2026-07-20', 'total' => '¥99', 'status' => 'completed', 'paid' => true, 'payment' => '支付宝'],
    ['id' => '#WB2', 'customer' => '李四', 'date' => '2026-07-21', 'total' => '¥88', 'status' => 'pending', 'paid' => false, 'payment' => '微信'],
]]);
check('Orders：模板同款表格类 + thead-sm + fs-xxs 表头', str_contains($ord, 'table-custom table-select table-hover') && str_contains($ord, 'thead-sm') && str_contains($ord, 'text-uppercase fs-xxs'));
check('Orders：客户头像 .avatar 包裹 + 付款圆点 + badge-soft 状态', str_contains($ord, 'avatar avatar-sm') && str_contains($ord, 'ti-point-filled') && str_contains($ord, 'badge-soft-success'));
check('Orders：xftable 接线（搜索/筛选/分页/全选/批删）', str_contains($ord, 'data-xf="xftable"') && str_contains($ord, 'data-xftable-search') && str_contains($ord, 'data-xftable-filter="status"') && str_contains($ord, 'data-xftable-check-all') && str_contains($ord, 'data-xftable-pagination'));
check('Orders：行携带 data-status/data-paid 供筛选精确匹配', str_contains($ord, 'data-status="pending"') && str_contains($ord, 'data-paid="0"'));

/* 16. 头像统一（P2/P7）：渲染输出中不得出现裸 rounded-circle + width= 头像 img（应为 .avatar 包裹）
   注意：源码扫描会因 $this->e() 的 -> 含 > 字符导致 [^>]* 提前终止而“假通过”，
   故改为扫描“组件渲染后的 HTML 输出”——渲染结果不含 -> 操作符，正则才能可靠命中。 */
Assets::reset();
$bare = 0;
$samples = [];
try {
    $samples[] = (string) XfAdmin::testimonial(['items' => [['avatar' => 'users/avatar-2.jpg', 'name' => '李四', 'text' => '好评', 'rating' => 5]]]);
    $samples[] = (string) XfAdmin::chip(['label' => '张三', 'avatar' => 'users/avatar-1.jpg']);
    $samples[] = (string) XfAdmin::teamMember(['members' => [['avatar' => 'users/avatar-1.jpg', 'name' => '张三', 'role' => '产品经理']]]);
    $samples[] = (string) XfAdmin::voteList(['items' => [['votes' => 3, 'title' => '议题', 'author' => ['avatar' => 'users/user-7.jpg', 'name' => '陈晓']]]]);
    $samples[] = (string) XfAdmin::commentThread(['items' => [['avatar' => 'users/avatar-1.jpg', 'user' => '张三', 'text' => '很好']]]);
    $samples[] = (string) XfAdmin::chatApp([
        'conversations' => [['name' => '李娜', 'avatar' => 'users/user-2.jpg']],
        'peer' => ['name' => '李娜', 'avatar' => 'users/user-2.jpg'],
        'messages' => [['from' => 'other', 'text' => '你好', 'avatar' => 'users/user-2.jpg']],
    ]);
    $samples[] = (string) XfAdmin::activityFeed(['items' => [['avatar' => 'users/avatar-1.jpg', 'title' => '操作', 'time' => '刚刚']]]);
} catch (Throwable $e) {
    check('头像样本渲染未抛异常', false);
}
$out = implode("\n", $samples);
if (preg_match('/<img[^>]*rounded-circle[^>]*width="\d+"/', $out)) {
    $bare++;
}
check('渲染输出中无裸 rounded-circle+width 头像 img（应为 .avatar 包裹）', $bare === 0);
// 正向校验：修复后的组件确实用 .avatar 包裹头像
check('Testimonial 头像用 .avatar 包裹', str_contains($out, 'class="avatar avatar-sm'));
check('Chip 头像用 .avatar 包裹', str_contains($out, 'class="avatar avatar-xs'));

/* 17. Kanban：对齐 INSPINIA project-kanban.html 规范结构 */
Assets::reset();
$kan = (string) XfAdmin::kanban(['columns' => [
    ['id' => 'todo', 'title' => '待办', 'variant' => 'danger', 'cards' => [
        ['title' => '设计首页', 'label' => '设计', 'variant' => 'info', 'text' => 't', 'members' => ['users/1.jpg'], 'due' => '今天', 'progress' => 60, 'comments' => 3, 'attachments' => 1],
    ]],
    ['id' => 'done', 'title' => '完成', 'cards' => []],
]]);
check('Kanban：.xf-kanban 外壳 + data-xf=kanban + .kanban-content 列容器 + .xf-kanban-col 列', str_contains($kan, 'xf-kanban') && str_contains($kan, 'data-xf="kanban"') && str_contains($kan, 'kanban-content') && str_contains($kan, 'xf-kanban-col'));
check('Kanban：卡片 badge-soft + ti-point-filled 标签 + xf-kanban-card-title 标题 + avatar-group-xs 成员', str_contains($kan, 'badge-soft-info') && str_contains($kan, 'ti-point-filled') && str_contains($kan, 'xf-kanban-card-title') && str_contains($kan, 'avatar-group avatar-group-xs'));
check('Kanban：拖拽容器 data-plugins=sortable + 截止日期 + 进度条 + 搜索框', str_contains($kan, 'data-plugins="sortable"') && str_contains($kan, 'ti-calendar-time') && str_contains($kan, 'progress-bar') && str_contains($kan, 'data-kanban-search'));

/* 18. EmailApp / MailList：对齐 INSPINIA email.html 表格式邮件行 */
Assets::reset();
$em = (string) XfAdmin::emailApp([
    'folders' => [['icon' => 'ti ti-inbox', 'name' => '收件箱', 'count' => 3, 'active' => true]],
    'messages' => [['id' => 1, 'from' => '张三', 'avatar' => 'users/1.jpg', 'subject' => '周末', 'preview' => 'p', 'time' => '10:30', 'unread' => true, 'starred' => false, 'attachments' => 1]],
    'selected' => ['from' => '李四', 'avatar' => 'users/2.jpg', 'from_email' => 'l@x.com', 'subject' => 'Re', 'time' => '昨天', 'body' => 'hi', 'attachments' => [['name' => 'a.pdf', 'size' => '1MB']]],
]);
check('EmailApp：三栏 .email-app + 左 list-custom 文件夹 + data-xf=email', str_contains($em, 'email-app') && str_contains($em, 'list-custom') && str_contains($em, 'data-xf="email"'));
check('EmailApp：中间 table 邮件行（勾选/星标/avatar-xs/未读/stretched-link/附件）', str_contains($em, 'table table-hover table-select') && str_contains($em, 'email-item-check') && str_contains($em, 'email-action-btn') && str_contains($em, 'avatar-xs') && str_contains($em, 'unread') && str_contains($em, 'stretched-link') && str_contains($em, 'ti-paperclip'));
check('EmailApp：右侧阅读窗格 + 回复/转发', str_contains($em, 'email-read') && str_contains($em, '回复') && str_contains($em, '转发'));

Assets::reset();
$ml = (string) XfAdmin::mailList(['title' => '收件箱', 'items' => [['from' => '张三', 'avatar' => 'users/1.jpg', 'subject' => 's', 'preview' => 'p', 'time' => '10:30', 'unread' => true, 'starred' => true]]]);
check('MailList：表格式邮件行一致结构', str_contains($ml, 'email-table') && str_contains($ml, 'stretched-link') && str_contains($ml, 'avatar-xs') && str_contains($ml, 'unread'));

/* 19. Nestable：对齐 INSPINIA misc-nestable.html 的 .nested-sortable 嵌套结构 */
Assets::reset();
$nes = (string) XfAdmin::nestable([
    'items' => [['content' => '设计', 'id' => 1, 'children' => [['content' => 'UI', 'id' => 11]]], '开发'],
    'handle' => true, 'input' => 'order',
]);
check('Nestable：根 list-group.nested-sortable + data-xf=nestable', str_contains($nes, 'list-group nested-sortable nested-sortable-handle') && str_contains($nes, 'data-xf="nestable"'));
check('Nestable：子级嵌套 list-group.nested-sortable + 把手 + data-id', str_contains($nes, '<div class="list-group nested-sortable nested-sortable-handle">') && str_contains($nes, 'sort-handle') && str_contains($nes, 'data-id="11"'));
check('Nestable：隐藏 input 同步排序', str_contains($nes, 'data-nestable-input'));

/* 20. Masonry：对齐 INSPINIA misc-masonry.html 的 row + col-* 结构 */
Assets::reset();
$msn = (string) XfAdmin::masonry(['columns' => 3, 'items' => ['<div class="card">A</div>', '<div class="card">B</div>']]);
check('Masonry：row g-4 容器 + data-xf=masonry + data-masonry', str_contains($msn, 'row g-4') && str_contains($msn, 'data-xf="masonry"') && str_contains($msn, 'data-masonry'));
check('Masonry：子项 col-xl-4 col-md-6 masonry-cell（3 列→xl-4）', str_contains($msn, 'col-xl-4 col-md-6 masonry-cell'));

/* 21. Calendar：对齐 INSPINIA calendar.html（卡片包裹 + 外部事件两栏 + bootstrap 主题） */
Assets::reset();
$cal = (string) XfAdmin::calendar([
    'editable' => true,
    'externalEvents' => [['label' => '工作', 'className' => 'bg-primary-subtle text-primary border-start border-3 border-primary']],
    'events' => [['title' => '会', 'start' => '2026-07-23', 'className' => 'bg-primary-subtle text-primary border-start border-3 border-primary']],
]);
check('Calendar：data-calendar-root 两栏 + #external-events 可拖拽源', str_contains($cal, 'data-calendar-root') && str_contains($cal, 'col-xl-3 col-lg-4 border-end') && str_contains($cal, 'id="external-events"') && str_contains($cal, 'external-event'));
check('Calendar：FullCalendar 配置对齐（bootstrap 主题 + 视图切换 + 可编辑/可拖入）', str_contains($cal, 'data-xf="calendar"') && str_contains($cal, 'themeSystem') && str_contains($cal, 'dayGridMonth,timeGridWeek,timeGridDay,listMonth') && str_contains($cal, 'editable'));

/* 22. DataTable 密度切换：density 按钮 + compact 初始类 */
Assets::reset();
$dtCompact = (string) XfAdmin::dataTable([
    'columns' => ['name' => '姓名', 'age' => '年龄'],
    'data' => [['name' => '张三', 'age' => 20]],
    'density' => 'compact',
    'buttons' => ['density'],
]);
check('DataTable density=compact：表格含 xf-dt-compact 紧凑类', str_contains($dtCompact, 'xf-dt-compact'));
check('DataTable density 按钮：xf-btn-density 扩展按钮存在', str_contains($dtCompact, 'xf-btn-density') && str_contains($dtCompact, 'xfButton'));

/* 23. DataTable 完整过滤栏 filter_bar：表单 + 字段 + 重置 + 导出按钮 */
Assets::reset();
$dtFilter = (string) XfAdmin::dataTable([
    'columns' => ['name' => '姓名', 'position' => '职位'],
    'data' => [['name' => '张三', 'position' => '工程师']],
    'buttons' => ['copy', 'excel', 'density'],
    'filter_bar' => [
        ['type' => 'search', 'name' => 'name', 'label' => '姓名', 'width' => 'col-md-4'],
        ['type' => 'select', 'name' => 'position', 'label' => '职位', 'options' => ['工程师' => '工程师']],
    ],
]);
check('DataTable filter_bar：form[data-xf-filter-for] 存在', str_contains($dtFilter, 'data-xf-filter-for'));
check('DataTable filter_bar：xf-filter 字段（data-filter=name）', str_contains($dtFilter, 'xf-filter') && str_contains($dtFilter, 'data-filter="name"'));
check('DataTable filter_bar：重置按钮 xf-filter-reset', str_contains($dtFilter, 'xf-filter-reset'));
check('DataTable 导出按钮：excel 按钮存在', str_contains($dtFilter, 'excelHtml5') || str_contains($dtFilter, 'ti-file-spreadsheet'));
check('DataTable 复制按钮：copy 按钮存在', str_contains($dtFilter, 'ti-copy'));

/* 24. 健壮性：全组件空数据渲染不抛异常 / 不产生 PHP 警告（生产可用基线）
   遍历 src/Components 下全部具体组件，以空配置 [] 渲染，捕获 Throwable 与 E_WARNING/E_NOTICE。 */
Assets::reset();
$compDir = __DIR__.'/../src/Components';
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($compDir));
$compClasses = [];
foreach ($rii as $f) {
    if (! $f->isFile() || $f->getExtension() !== 'php') {
        continue;
    }
    $rel = preg_replace('/\.php$/', '', substr($f->getPathname(), strlen($compDir) + 1));
    $cls = 'zxf\\XfAdmin\\Components\\'.str_replace('/', '\\', $rel);
    if ($cls === 'zxf\\XfAdmin\\Components\\Component') {
        continue;
    } // 抽象基类不可实例化
    // 仅统计「组件」：src/Components 下还包含列抽象（Table\Column 等）与动作抽象
    // （Actions\Action），它们不是 Component 子类，不参与「组件渲染健壮性」断言
    if (! is_subclass_of($cls, Component::class)) {
        continue;
    }
    if (class_exists($cls) && (new ReflectionClass($cls))->isAbstract()) {
        continue;
    } // 其它抽象基类同样跳过
    $compClasses[] = $cls;
}
$bad = 0;
foreach ($compClasses as $cls) {
    if (! class_exists($cls)) {
        continue;
    }
    $errs = [];
    set_error_handler(function ($no, $str) use (&$errs) {
        if (! (error_reporting() & $no)) {
            return;
        }
        $errs[] = "WARN: $str";
    });
    try {
        $out = (string) new $cls([]);
        if (! is_string($out)) {
            $errs[] = 'render-not-string';
        }
    } catch (Throwable $e) {
        $errs[] = 'THROW: '.get_class($e).': '.$e->getMessage();
    }
    restore_error_handler();
    if ($errs) {
        $bad++;
        fwrite(STDERR, "组件健壮性异常 $cls: ".implode('; ', array_slice($errs, 0, 2)).PHP_EOL);
    }
}
check('全组件空数据渲染无异常/警告（'.count($compClasses).' 个组件）', $bad === 0);

/* 25. 安全性：用户输入经转义，不外泄原始脚本 / 不破坏属性
   - ActivityFeed.text 为纯文本槽位，应被转义（无裸 <script>）
   - ActivityFeed.href / target 等属性值经 e() 转义，引号与 < 不逃逸 */
Assets::reset();
$xss = '<script>alert(1)</script>';
$break = '" onmouseover="alert(2)" x="';
$sec = (string) XfAdmin::activityFeed(['items' => [
    ['user' => $xss, 'action' => $xss, 'text' => $xss, 'time' => $xss,
        'href' => $break, 'target' => $xss],
]]);
check('ActivityFeed 纯文本槽位转义：无裸 <script>', ! str_contains($sec, '<script>alert(1)</script>'));
check('ActivityFeed 属性值转义：引号/事件处理器不逃逸', ! str_contains($sec, 'onmouseover="alert(2)"'));
check('ActivityFeed 属性值转义：< 被转义为 &lt;', str_contains($sec, '&lt;script&gt;'));

/* 26. DataTable 交互增强：bulk / row_detail / row_group / state_save / export */
Assets::reset();
$dtRows = [
    ['id' => 1, 'name' => '张三', 'dept' => '技术部'],
    ['id' => 2, 'name' => '李四', 'dept' => '市场部'],
];
$dtHtml = (string) XfAdmin::datatable([
    'id' => 'dt-reg-enh',
    'data' => $dtRows,
    'state_save' => true,
    'export' => ['copy', 'csv'],
    'bulk' => ['actions' => [
        ['label' => '删除', 'url' => '/x/del?ids={ids}', 'confirm' => '确认？', 'reload' => false],
    ]],
    'row_detail' => ['columns' => ['name', 'dept']],
    'row_group' => 'dept',
    'columns' => [
        ['data' => 'name', 'title' => '姓名'],
        ['data' => 'dept', 'title' => '部门'],
    ],
]);
check('DataTable stateSave 写入 dt 配置', str_contains($dtHtml, 'stateSave'));
check('DataTable rowDetail/bulk/rowGroup 写入 xf 配置',
    str_contains($dtHtml, 'rowDetail') && str_contains($dtHtml, 'bulk') && str_contains($dtHtml, 'rowGroup'));
check('DataTable 辅助列注入（选择列在前、明细列次之）',
    str_contains($dtHtml, 'xf-dt-select-col') && str_contains($dtHtml, 'xf-dt-detail-col')
    && strpos($dtHtml, 'xf-dt-select-col') < strpos($dtHtml, 'xf-dt-detail-col'));
check('DataTable 批量操作栏渲染（含 {ids} 占位与确认文案）',
    str_contains($dtHtml, 'xf-dt-bulk') && str_contains($dtHtml, 'data-xf-bulk-action')
    && str_contains($dtHtml, '{ids}') && str_contains($dtHtml, 'data-reload="0"'));
check('DataTable export 生成导出按钮', str_contains($dtHtml, '"buttons"') || str_contains($dtHtml, 'buttons'));
check('DataTable thead th 带列 class', str_contains($dtHtml, '<th class="xf-dt-select-col">'));

/* 27. DataTable row_group 字符串写法兼容 + row_detail 与响应式互斥 */
Assets::reset();
$dtHtml2 = (string) XfAdmin::datatable([
    'id' => 'dt-reg-rg',
    'data' => $dtRows,
    'responsive' => true,
    'row_detail' => true,
    'columns' => [['data' => 'name', 'title' => '姓名']],
]);
check('DataTable row_detail 启用时关闭 responsive（首列互斥）', ! str_contains($dtHtml2, '"responsive":true'));

/* 28. DataTable data-xf-config JSON 特殊字符安全（< > & 不裸露在属性中） */
Assets::reset();
$dtHtml3 = (string) XfAdmin::datatable([
    'id' => 'dt-reg-xss',
    'data' => [['id' => 1, 'name' => 'x']],
    'bulk' => ['actions' => [['label' => '</div><script>alert(1)</script>', 'url' => '/x?a=1&b=2']]],
    'columns' => [['data' => 'name', 'title' => '姓名']],
]);
preg_match('/data-xf-config="([^"]*)"/', $dtHtml3, $xm);
check('DataTable 配置 JSON 中 </script> 不裸露', isset($xm[1]) && ! str_contains($xm[1], '</script>'));

/* 29. XfAdmin::has() 大小写不敏感（与 component() 兜底一致） */
check('XfAdmin::has 精确命中', XfAdmin::has('dataTable'));
check('XfAdmin::has 大小写不敏感命中 datatable', XfAdmin::has('datatable'));
check('XfAdmin::has 大小写不敏感命中 DataTable', XfAdmin::has('DataTable'));
check('XfAdmin::has 不存在别名返回 false', ! XfAdmin::has('noSuchComponent_xyz'));

/* 30. DataTable scroll_y / scroll_x / fixed_columns 接线（横向滚动 + sticky 固定列） */
Assets::reset();
$dtScroll = (string) XfAdmin::datatable([
    'id' => 'dt-reg-scroll',
    'data' => [['id' => 1, 'name' => '张三']],
    'scroll_y' => '420px',
    'scroll_x' => true,
    'fixed_columns' => ['left' => 1, 'right' => 1],
    'columns' => [['data' => 'name', 'title' => '姓名']],
]);
preg_match('/data-xf-config="([^"]*)"/', $dtScroll, $xs);
$scfg = isset($xs[1]) ? json_decode(html_entity_decode($xs[1], ENT_QUOTES), true) : [];
check('DataTable scrollY 写入配置', isset($scfg['dt']['scrollY']) && $scfg['dt']['scrollY'] === '420px');
check('DataTable scrollX 写入配置', ! empty($scfg['dt']['scrollX']));
check('DataTable 固定列 → fixedColumns 左右都下发', isset($scfg['fixedColumns']['left'], $scfg['fixedColumns']['right']) && $scfg['fixedColumns']['left'] === 1 && $scfg['fixedColumns']['right'] === 1);

/* 31. DataTable 客户端大数据集自动 deferRender（阈值 100） */
Assets::reset();
$big = [];
for ($i = 1; $i <= 150; $i++) {
    $big[] = ['id' => $i, 'name' => 'U'.$i];
}
$dtBig = (string) XfAdmin::datatable(['id' => 'dt-reg-big', 'data' => $big, 'columns' => [['data' => 'name', 'title' => '姓名']]]);
preg_match('/data-xf-config="([^"]*)"/', $dtBig, $xb);
$bcfg = isset($xb[1]) ? json_decode(html_entity_decode($xb[1], ENT_QUOTES), true) : [];
check('DataTable 150 行客户端数据自动开启 deferRender', ! empty($bcfg['dt']['deferRender']));

/* 32. DataTable 小数据集不开启 deferRender（保持 select-all 行为）/ 显式 defer_render=false 可禁用 */
Assets::reset();
$small = (string) XfAdmin::datatable(['id' => 'dt-reg-small', 'data' => [['id' => 1, 'name' => 'x']], 'columns' => [['data' => 'name', 'title' => '姓名']]]);
preg_match('/data-xf-config="([^"]*)"/', $small, $xs2);
$scfg2 = isset($xs2[1]) ? json_decode(html_entity_decode($xs2[1], ENT_QUOTES), true) : [];
check('DataTable 小数据集不自动开启 deferRender', empty($scfg2['dt']['deferRender']));
Assets::reset();
$noDefer = (string) XfAdmin::datatable(['id' => 'dt-reg-nodef', 'data' => $big, 'defer_render' => false, 'columns' => [['data' => 'name', 'title' => '姓名']]]);
preg_match('/data-xf-config="([^"]*)"/', $noDefer, $xn);
$ncfg = isset($xn[1]) ? json_decode(html_entity_decode($xn[1], ENT_QUOTES), true) : [];
check('DataTable defer_render=false 显式禁用', empty($ncfg['dt']['deferRender']));

/* 33. DataTable 边界：空 columns + 空 data 不抛异常、可正常渲染空 tbody */
Assets::reset();
$emptyDt = (string) XfAdmin::datatable(['id' => 'dt-reg-empty', 'data' => [], 'columns' => []]);
// 注：表头现默认带模板风格 class（thead-sm text-uppercase fs-xxs），故断言 <thead 前缀而非 <thead>
check('DataTable 空 columns/data 正常渲染（含 thead/tbody 容器）', str_contains($emptyDt, 'data-xf="datatable"') && str_contains($emptyDt, '<thead') && str_contains($emptyDt, '<tbody>'));

/* 33b. DataTable 默认外观与 INSPINIA 模板一致（斑马纹 + 垂直居中 + 模板表头） */
Assets::reset();
$tplLook = (string) XfAdmin::datatable(['id' => 'dt-reg-look', 'data' => [], 'columns' => [['data' => 'a', 'title' => 'A']]]);
check('DataTable 默认 table-striped（同模板）', str_contains($tplLook, 'table-striped'));
check('DataTable 默认 align-middle（同模板）', str_contains($tplLook, 'align-middle'));
check('DataTable 默认表头 thead-sm text-uppercase fs-xxs（同模板）', str_contains($tplLook, 'thead-sm text-uppercase fs-xxs'));

/* 34. XfAdmin::asset / img 幂等性与外链透传 */
Assets::reset();
$a1 = XfAdmin::asset('images/users/1.jpg');
$a2 = XfAdmin::asset($a1);   // 二次 asset 不应拼两遍
check('XfAdmin::asset 幂等（不重复拼接基址）', $a1 === $a2 && substr_count($a1, '//') <= 1);
check('XfAdmin::img 外链原样返回', XfAdmin::img('https://example.com/x.png') === 'https://example.com/x.png');
check('XfAdmin::img data:uri 原样返回', XfAdmin::img('data:image/png;base64,AAAA') === 'data:image/png;base64,AAAA');
check('XfAdmin::img 相对路径经 asset 解析', str_starts_with(XfAdmin::img('users/1.jpg'), 'http') || str_contains(XfAdmin::img('users/1.jpg'), '/zxf/xfadmin/'));

/* 35. 新组件：MetricCard 指标卡（计数动画 + 迷你图配置） */
Assets::reset();
$mc = (string) XfAdmin::metricCard(['title' => '收入', 'value' => 1234, 'prefix' => '¥', 'trend' => 5.5, 'chart' => 'donut', 'data' => [1, 2, 3]]);
check('MetricCard 输出计数元素与迷你图配置', str_contains($mc, 'data-xf-count="1234"') && str_contains($mc, 'data-xf="metric-chart"') && str_contains($mc, 'text-success'));
$mcDown = (string) XfAdmin::metricCard(['title' => 'x', 'value' => 1, 'trend' => -2, 'chart' => null]);
check('MetricCard 负趋势红色下降箭头', str_contains($mcDown, 'text-danger') && str_contains($mcDown, 'arrow-down'));

/* 36. 新组件：Animate 动画包装（load 直接输出类 / hover 延迟触发） */
Assets::reset();
$anLoad = (string) XfAdmin::animate(['animation' => 'bounce', 'trigger' => 'load', 'content' => 'X']);
check('Animate load 触发直接输出 animate__ 类', str_contains($anLoad, 'animate__animated') && str_contains($anLoad, 'animate__bounce'));
$anHover = (string) XfAdmin::animate(['animation' => 'pulse', 'trigger' => 'hover', 'infinite' => true, 'content' => 'X']);
check('Animate hover 触发不预置动画类且含修饰类', ! str_contains($anHover, 'animate__pulse') && str_contains($anHover, 'animate__infinite') && str_contains($anHover, 'data-xf-trigger="hover"'));

/* 37. 新组件：GoogleMap（免 Key iframe 嵌入）与 ApexTree（头像解析） */
Assets::reset();
$gm = (string) XfAdmin::googleMap(['place' => '北京', 'zoom' => 10, 'maptype' => 'satellite']);
check('GoogleMap 输出 iframe 嵌入且带卫星图层参数', str_contains($gm, 'maps.google.com/maps') && str_contains($gm, 'output=embed') && str_contains($gm, 't=k'));
$at = (string) XfAdmin::apexTree(['data' => ['id' => '1', 'name' => 'A', 'avatar' => 'users/user-1.jpg', 'children' => [['id' => '2', 'name' => 'B']]]]);
preg_match('/data-xf-config="([^"]*)"/', $at, $atm);
$atCfg = isset($atm[1]) ? json_decode(html_entity_decode($atm[1], ENT_QUOTES), true) : [];
check('ApexTree 输出配置且头像经 img 解析', str_contains($at, 'data-xf="apextree"') && str_contains((string) ($atCfg['data']['avatar'] ?? ''), '/zxf/xfadmin/images/users/user-1.jpg'));

/* 37b. 新组件：ApexSankey（桑基图，nodes/edges 结构 + 字符串节点简写） */
Assets::reset();
$sk = (string) XfAdmin::apexSankey([
    'height' => 360,
    'nodes' => ['oil', ['id' => 'coal', 'title' => '煤炭', 'color' => '#fa5c7c']],
    'edges' => [['source' => 'oil', 'target' => 'energy', 'value' => 15, 'color' => '#ffe5eb']],
]);
check('ApexSankey 输出 data-xf 声明与容器', str_contains($sk, 'data-xf="apexsankey"') && str_contains($sk, 'class="xf-apexsankey"'));
preg_match('/data-xf-config="([^"]*)"/', $sk, $skm);
$skCfg = isset($skm[1]) ? json_decode(html_entity_decode($skm[1], ENT_QUOTES), true) : [];
check('ApexSankey 节点规范：字符串简写补 title、id 保留、连线保留 value/color',
    isset($skCfg['nodes'][0]['title']) && $skCfg['nodes'][0]['title'] === 'oil'
    && $skCfg['nodes'][1]['title'] === '煤炭' && ($skCfg['nodes'][1]['color'] ?? '') === '#fa5c7c'
    && $skCfg['edges'][0]['value'] === 15 && ($skCfg['edges'][0]['color'] ?? '') === '#ffe5eb');
check('ApexSankey 资源接线（apexsankey + 全局 SVG 隔离护栏 + svg.min.js）',
    str_contains(Assets::instance()->scripts(), 'apexsankey.min.js')
    && str_contains(Assets::instance()->scripts(), 'svg.min.js')
    && str_contains(Assets::instance()->scripts(), 'svg-guard-pre.js')
    && str_contains(Assets::instance()->scripts(), 'svg-guard-post.js'));
check('ApexSankey 加载顺序：护栏在前、svg 在中、apexsankey 在后、后置护栏收尾',
    (function ($s) {
        $pre = strpos($s, 'svg-guard-pre.js');
        $svg = strpos($s, 'svg.min.js');
        $ask = strpos($s, 'apexsankey.min.js');
        $post = strpos($s, 'svg-guard-post.js');

        return $pre !== false && $svg !== false && $ask !== false && $post !== false
            && $pre < $svg && $svg < $ask && $ask < $post;
    })(Assets::instance()->scripts()));

/* 38. 新组件：Terms（有目录启用 scrollspy / 无目录不启用，避免 #! 选择器异常） */
Assets::reset();
$tWith = (string) XfAdmin::terms(['sections' => [['id' => 'a', 'title' => 'A', 'content' => 'x']], 'toc' => true]);
$tNo = (string) XfAdmin::terms(['sections' => [['id' => 'a', 'title' => 'A', 'content' => 'x']], 'toc' => false]);
check('Terms 有目录时启用 scrollspy', str_contains($tWith, 'data-bs-spy="scroll"'));
check('Terms 无目录时不输出 scrollspy 属性', ! str_contains($tNo, 'data-bs-spy'));

/* 39. DataTable：page 弹窗单元格 / js: 自定义渲染器 / filter_bar 自定义 html 控件 */
Assets::reset();
$dtNew = (string) XfAdmin::datatable([
    'id' => 'dt-reg-new', 'data' => [['id' => 1, 'name' => 'x']],
    'columns' => [
        ['data' => 'name', 'title' => '名', 'render' => ['type' => 'page', 'url' => '/e/{id}', 'title' => '编辑 #{id}']],
        ['data' => 'id', 'title' => 'ID', 'render' => 'js:myCell'],
    ],
    'filter_bar' => [
        ['type' => 'search', 'name' => 'kw', 'label' => '关键词'],
        ['html' => '<input class="xf-filter" data-filter="grade" value="">', 'width' => 'col-3'],
    ],
]);
check('DataTable page 渲染器进入列配置', str_contains($dtNew, 'page') && str_contains($dtNew, '/e/{id}'));
check('DataTable js: 自定义渲染器进入列配置', str_contains($dtNew, 'js:myCell'));
check('DataTable filter_bar 自定义 html 控件原样注入', str_contains($dtNew, 'data-filter="grade"') && str_contains($dtNew, 'col-3'));

/* 40. Form：horizontal 布局输出 Grid 类与标签宽度变量 */
Assets::reset();
$fh = (string) XfAdmin::form(['layout' => 'horizontal', 'label_width' => 200, 'fields' => ['<div class="mb-3"><label class="form-label">A</label><input class="form-control"></div>']]);
check('Form horizontal 布局输出 xf-form-horizontal 与 --xf-label-width', str_contains($fh, 'xf-form-horizontal') && str_contains($fh, '--xf-label-width:200px'));
$fi = (string) XfAdmin::form(['layout' => 'inline', 'fields' => ['<input>']]);
check('Form layout=inline 等价旧 inline 写法', str_contains($fi, 'row-cols-lg-auto'));

/* 41. DataTable qr 渲染器：按需注入 qrcode 库 + 列配置含 type=qr（支持 URL/文本/中文） */
Assets::reset();
$dtQr = (string) XfAdmin::datatable([
    'id' => 'dt-reg-qr',
    'data' => [['id' => 1, 'url' => 'https://example.com/1']],
    'columns' => [
        ['data' => 'url', 'title' => '二维码', 'render' => ['type' => 'qr', 'text' => '{url}', 'size' => 96]],
    ],
]);
check('DataTable qr 列自动注入 qrcode.min.js', str_contains(Assets::instance()->scripts(), 'qrcode.min.js'));
preg_match('/data-xf-config="([^"]*)"/', $dtQr, $xq);
$qcfg = isset($xq[1]) ? json_decode(html_entity_decode($xq[1], ENT_QUOTES), true) : [];
$foundQr = false;
foreach (($qcfg['dt']['columns'] ?? []) as $c) {
    if (($c['xfRender']['type'] ?? null) === 'qr') {
        $foundQr = true;
        break;
    }
}
check('DataTable qr 列配置含 type=qr', $foundQr);

/* 42. 报表 filter_bar 前后端约定（运营报表依赖）：daterange 控件名为 date 时
   必须输出 data-filter="date_from"/"date_to"，后端 AdminData::query 已对所有数据集
   全局挂载该日期过滤规则；select 控件输出对应 data-filter；form 绑定目标表 id。 */
Assets::reset();
$dtReport = (string) XfAdmin::datatable([
    'id' => 'dt-report-detail',
    'ajax' => '/admin/api/data/logs',
    'filter_bar' => [
        ['name' => 'date', 'label' => '时间范围', 'type' => 'daterange'],
        ['name' => 'level', 'label' => '级别', 'type' => 'select', 'options' => ['ERROR' => 'ERROR']],
    ],
    'columns' => ['id' => 'ID', 'level' => '级别'],
]);
check('报表 filter_bar：daterange 输出 data-filter="date_from"', str_contains($dtReport, 'data-filter="date_from"'));
check('报表 filter_bar：daterange 输出 data-filter="date_to"', str_contains($dtReport, 'data-filter="date_to"'));
check('报表 filter_bar：select 输出 data-filter="level"', str_contains($dtReport, 'data-filter="level"'));
check('报表 filter_bar：form[data-xf-filter-for="dt-report-detail"] 绑定目标表', str_contains($dtReport, 'data-xf-filter-for="dt-report-detail"'));

/* 43. 新增组件 importExport（批量导入/导出）：导出下拉 + 导入模态框，及简写形态 */
Assets::reset();
$ieFull = (string) XfAdmin::importExport([
    'exports' => [
        ['label' => 'CSV', 'format' => 'csv', 'url' => '/x/export?fmt=csv'],
        ['label' => 'Excel', 'format' => 'xlsx', 'url' => '/x/export?fmt=xlsx'],
    ],
    'import' => ['url' => '/x/import', 'accept' => '.csv,.xlsx', 'title' => '导入用户'],
    'csrf' => '<input type="hidden" name="_token" value="tok">',
]);
check('importExport：导出下拉 + 两项导出', str_contains($ieFull, 'dropdown-menu') && substr_count($ieFull, 'dropdown-item') === 2);
check('importExport：导入模态框 + 文件域', str_contains($ieFull, 'modal fade') && str_contains($ieFull, 'type="file"') && str_contains($ieFull, 'name="file"'));
check('importExport：导入表单 action 指向后端', str_contains($ieFull, 'action="/x/import"') && str_contains($ieFull, 'enctype="multipart/form-data"'));
check('importExport：CSRF 隐藏域被注入', str_contains($ieFull, '_token') && str_contains($ieFull, 'tok'));

Assets::reset();
$ieShort = (string) XfAdmin::importExport([
    'export_url' => '/x/export?fmt=',
    'formats' => ['csv', 'json'],
]);
check('importExport：export_url+formats 简写自动生成导出项', substr_count($ieShort, 'dropdown-item') === 2
    && str_contains($ieShort, '/x/export?fmt=csv') && str_contains($ieShort, '/x/export?fmt=json'));

Assets::reset();
$ieImportOnly = (string) XfAdmin::importExport(['import' => ['url' => '/x/i']]);
check('importExport：仅导入时不渲染导出下拉', str_contains($ieImportOnly, 'modal') && ! str_contains($ieImportOnly, 'dropdown-menu'));

Assets::reset();
$ieExportOnly = (string) XfAdmin::importExport(['exports' => [['label' => 'CSV', 'url' => '/x/csv']]]);
check('importExport：仅导出时不渲染导入模态框', str_contains($ieExportOnly, 'dropdown-item') && ! str_contains($ieExportOnly, 'modal fade'));

/* ===== DataTable 增强能力回归（固定任意列 / 自定义搜索 / 渲染器对齐）===== */

// 1. fixed_columns 精确列索引：固定中间列（indexes 含中间索引，方向正确）
Assets::reset();
$dtFixedMid = (string) XfAdmin::dataTable([
    'id' => 'dt-fixed-mid',
    'columns' => [
        ['key' => 'id', 'label' => 'ID'],
        ['key' => 'name', 'label' => '名称'],
        ['key' => 'status', 'label' => '状态'],
        ['key' => 'created_at', 'label' => '创建时间'],
    ],
    'fixed_columns' => ['indexes' => [0, 2, 3 => 'right']],
]);
preg_match('/data-xf-config="([^"]+)"/', $dtFixedMid, $fixedMatch);
$fixedCfg = isset($fixedMatch[1]) ? json_decode(html_entity_decode($fixedMatch[1]), true) : [];
check('DataTable fixed_columns 精确索引产出 indexes 映射', isset($fixedCfg['fixedColumns']['indexes']));
check('DataTable 固定中间列：索引 2 固定到左侧', ($fixedCfg['fixedColumns']['indexes']['2'] ?? null) === 'left');
check('DataTable 固定索引 3 到右侧', ($fixedCfg['fixedColumns']['indexes']['3'] ?? null) === 'right');

// 2. fixed_columns 按字段名固定
Assets::reset();
$dtFixedFields = (string) XfAdmin::dataTable([
    'columns' => [
        ['key' => 'id', 'label' => 'ID'],
        ['key' => 'name', 'label' => '名称'],
    ],
    'fixed_columns' => ['fields' => ['name']],
]);
preg_match('/data-xf-config="([^"]+)"/', $dtFixedFields, $ffMatch);
$ffCfg = isset($ffMatch[1]) ? json_decode(html_entity_decode($ffMatch[1]), true) : [];
check('DataTable fixed_columns 按字段名解析为索引 1', ($ffCfg['fixedColumns']['indexes']['1'] ?? null) === 'left');

// 3. 自定义搜索表单真实渲染（不再只是空占位）
Assets::reset();
$dtSearch = (string) XfAdmin::dataTable([
    'id' => 'dt-search',
    'columns' => [
        ['key' => 'id', 'label' => 'ID'],
        ['key' => 'name', 'label' => '名称'],
    ],
    'show_custom_search' => true,
]);
check('DataTable 自定义搜索：渲染 .custom-datatable-search 面板', str_contains($dtSearch, 'custom-datatable-search'));
check('DataTable 自定义搜索：含搜索切换按钮', str_contains($dtSearch, 'date-table-tools-search-btn'));
check('DataTable 自定义搜索：按列生成 data-xf-search 字段', str_contains($dtSearch, 'data-xf-search="name"'));

// 4. show_custom_search=false 时无搜索面板
Assets::reset();
$dtNoSearch = (string) XfAdmin::dataTable([
    'columns' => [['key' => 'id', 'label' => 'ID']],
    'show_custom_search' => false,
]);
check('DataTable show_custom_search=false 不渲染搜索面板', ! str_contains($dtNoSearch, 'custom-datatable-search'));

// 5. 渲染器白名单对齐：avatarStack / money / select 等快捷写法生效
Assets::reset();
$dtShortcuts = (string) XfAdmin::dataTable([
    'columns' => [
        ['key' => 'avatar', 'avatarStack' => true],
        ['key' => 'amount', 'money' => true],
        ['key' => 'status', 'select' => ['options' => ['1' => '启用']]],
    ],
]);
preg_match('/data-xf-config="([^"]+)"/', $dtShortcuts, $scMatch);
$scCfg = isset($scMatch[1]) ? json_decode(html_entity_decode($scMatch[1]), true) : [];
$colTypes = array_column(array_column($scCfg['dt']['columns'] ?? [], 'xfRender'), 'type');
check('渲染器白名单：avatarStack 快捷写法生效', in_array('avatarStack', $colTypes, true));
check('渲染器白名单：money 快捷写法生效', in_array('money', $colTypes, true));
check('渲染器白名单：select 快捷写法生效', in_array('select', $colTypes, true));

/* 6. 后台声明式组件：rowActions / adminBehaviors / adminThemeHead 输出声明节点与 HEX 转义配置 */
Assets::reset();
$rowActionsHtml = (string) XfAdmin::rowActions([
    'selector' => '.btn-op',
    'table' => '#dt-users',
    'confirm_delete' => '确认删除？',
    'delete_class' => 'btn-del',
]);
check('rowActions 输出 data-xf 声明节点', str_contains($rowActionsHtml, 'data-xf="rowActions"'));
check('rowActions 配置含 selector/table', str_contains($rowActionsHtml, 'selector')
    && str_contains($rowActionsHtml, 'dt-users'));

Assets::reset();
$behaviorsHtml = (string) XfAdmin::adminBehaviors([
    'logout' => ['selector' => '.logout', 'url' => '/logout', 'token' => 't'],
    'theme' => true,
]);
check('adminBehaviors 输出 data-xf 声明节点', str_contains($behaviorsHtml, 'data-xf="adminBehaviors"'));
check('adminBehaviors 配置 JSON 经 HEX 转义（无裸引号破裂）', str_contains($behaviorsHtml, 'data-xf-config'));
check('adminBehaviors 配置含 logout 与 theme', str_contains($behaviorsHtml, 'logout')
    && str_contains($behaviorsHtml, 'theme'));

Assets::reset();
$themeHeadHtml = (string) XfAdmin::adminThemeHead(['storageKey' => 'my_theme']);
check('adminThemeHead 输出同步 <script> 引导', str_contains($themeHeadHtml, '<script>')
    && str_contains($themeHeadHtml, 'my_theme'));
check('adminThemeHead 净化非法键名', str_contains((string) XfAdmin::adminThemeHead(['storageKey' => 'bad-key!']), 'badkey'));

/* ===== 7. 操作列自动右固定（auto_fix_actions）=====
 * 目标：任何使用 dataTable 且含操作列的表格，操作列都精确固定到最右侧，始终可见。
 * 识别形态：key=actions / label=操作 / actions 数组 / render=actions|dropdown|buttons。
 */
$afParse = static function (string $html): array {
    if (! preg_match('/data-xf-config="([^"]+)"/', $html, $m)) {
        return [];
    }

    return json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), true) ?: [];
};

// 7.1 纯 key=actions（无 actions 数组、无 render）——项目里 Article/Spider/Log 的写法
Assets::reset();
$afKey = $afParse((string) XfAdmin::dataTable([
    'columns' => [
        ['key' => 'title', 'label' => '标题'],
        ['key' => 'actions', 'label' => '操作', 'sortable' => false],
    ],
]));
check('操作列自动右固定：纯 key=actions 被识别并固定到右侧', ($afKey['fixedColumns']['indexes']['1'] ?? null) === 'right');
check('操作列自动右固定：产出 right=0（按索引精确固定，非取末列）', ($afKey['fixedColumns']['right'] ?? null) === 0);
check('操作列自动右固定：启用横向滚动保证固定生效', ! empty($afKey['dt']['scrollX']));

// 7.2 label=操作（英文/中文标题，key 非 actions）
Assets::reset();
$afLabel = $afParse((string) XfAdmin::dataTable([
    'columns' => [
        ['key' => 'title', 'label' => '标题'],
        ['key' => 'opts', 'label' => '操作'],
    ],
]));
check('操作列自动右固定：label=操作 被识别', ($afLabel['fixedColumns']['indexes']['1'] ?? null) === 'right');

Assets::reset();
$afEn = $afParse((string) XfAdmin::dataTable([
    'columns' => [
        ['key' => 'title', 'label' => 'Title'],
        ['key' => 'op', 'label' => 'Operation'],
    ],
]));
check('操作列自动右固定：英文 label=Operation 被识别', ($afEn['fixedColumns']['indexes']['1'] ?? null) === 'right');

// 7.3 actions 数组 + bulk 辅助列：辅助列插到最前后索引仍精确
Assets::reset();
$afBulk = $afParse((string) XfAdmin::dataTable([
    'bulk' => true,
    'columns' => [
        ['key' => 'id', 'label' => 'ID'],
        ['key' => 'name', 'label' => '名称'],
        ['key' => 'actions', 'label' => '操作', 'actions' => [['label' => '编辑', 'url' => '/e']]],
    ],
]));
check('操作列自动右固定：bulk 辅助列插入后索引精确为 3', ($afBulk['fixedColumns']['indexes']['3'] ?? null) === 'right');
check('操作列自动右固定：bulk 辅助列自身不被误冻结', ! isset($afBulk['fixedColumns']['indexes']['0']));

// 7.4 操作列不在末位：从操作列起至末列整体右固定（保证冻结区连续、无遮挡）
Assets::reset();
$afMid = $afParse((string) XfAdmin::dataTable([
    'columns' => [
        ['key' => 'title', 'label' => '标题'],
        ['key' => 'actions', 'label' => '操作'],
        ['key' => 'created_at', 'label' => '创建时间'],
    ],
]));
check('操作列自动右固定：操作列在中间时精确定位索引 1', ($afMid['fixedColumns']['indexes']['1'] ?? null) === 'right');
check('操作列自动右固定：中间操作列时其右侧列一并冻结（连续组，无遮挡）', ($afMid['fixedColumns']['indexes']['2'] ?? null) === 'right');
check('操作列自动右固定：中间操作列之前的普通列不冻结', ! isset($afMid['fixedColumns']['indexes']['0']));

// 7.5 render 类型为操作型
Assets::reset();
$afRender = $afParse((string) XfAdmin::dataTable([
    'columns' => [
        ['key' => 'title', 'label' => '标题'],
        ['key' => 'op', 'render' => ['type' => 'dropdown', 'items' => []]],
    ],
]));
check('操作列自动右固定：render=dropdown 被识别', ($afRender['fixedColumns']['indexes']['1'] ?? null) === 'right');

// 7.6 显式 fixed_columns 优先级高于自动探测，不被覆盖
Assets::reset();
$afExplicit = $afParse((string) XfAdmin::dataTable([
    'columns' => [
        ['key' => 'id', 'label' => 'ID'],
        ['key' => 'actions', 'label' => '操作'],
    ],
    'fixed_columns' => ['left' => 1],
]));
check('操作列自动右固定：显式 left=1 保留', ($afExplicit['fixedColumns']['left'] ?? null) === 1);
check('操作列自动右固定：显式声明的列方向不被自动 right 覆盖', ($afExplicit['fixedColumns']['indexes']['0'] ?? null) === 'left');
check('操作列自动右固定：未显式声明的操作列仍自动右固定', ($afExplicit['fixedColumns']['indexes']['1'] ?? null) === 'right');

// 7.7 fixed_columns=false / auto_fix_actions=false 关闭自动固定
Assets::reset();
$afOff = $afParse((string) XfAdmin::dataTable([
    'columns' => [['key' => 'title', 'label' => '标题'], ['key' => 'actions', 'label' => '操作']],
    'fixed_columns' => false,
]));
check('操作列自动右固定：fixed_columns=false 完全关闭', ! isset($afOff['fixedColumns']));

Assets::reset();
$afOptOff = $afParse((string) XfAdmin::dataTable([
    'columns' => [['key' => 'title', 'label' => '标题'], ['key' => 'actions', 'label' => '操作']],
    'auto_fix_actions' => false,
]));
check('操作列自动右固定：auto_fix_actions=false 仅关闭自动固定', ! isset($afOptOff['fixedColumns']));

// 7.8 scroll_x=false 时不强行开启横向滚动/固定
Assets::reset();
$afNoScroll = $afParse((string) XfAdmin::dataTable([
    'columns' => [['key' => 'title', 'label' => '标题'], ['key' => 'actions', 'label' => '操作']],
    'scroll_x' => false,
]));
check('操作列自动右固定：scroll_x=false 不自动固定', ! isset($afNoScroll['fixedColumns']));

/* ------------------------------------------------------------------ */
/* 审查缺陷回归：XSS / 健壮性 / 前端契约 */
/* ------------------------------------------------------------------ */
function noWarn(callable $fn): bool
{
    $warnings = [];
    set_error_handler(static function (int $no, string $str) use (&$warnings): bool {
        $warnings[] = $str;

        return true;
    }, E_WARNING | E_NOTICE);
    try {
        $fn();
    } finally {
        restore_error_handler();
    }

    return $warnings === [];
}

$regPayload = '" onmouseover="alert(1)';
$regUrlClean = static function (string $html): bool {
    return ! str_contains($html, 'onmouseover="alert') && str_contains($html, '&quot;');
};
check('Footer groups.items[].url 注入被转义', $regUrlClean((string) XfAdmin::footer([
    'groups' => [['title' => 'G', 'items' => [['label' => 'L', 'url' => $regPayload]]]],
])));
check('Footer links[].url 注入被转义', $regUrlClean((string) XfAdmin::footer([
    'links' => [['label' => 'L', 'url' => $regPayload]],
])));
check('Footer icp_url 注入被转义', $regUrlClean((string) XfAdmin::footer([
    'icp' => 'ICP', 'icp_url' => $regPayload,
])));
check('Footer police_url 注入被转义', $regUrlClean((string) XfAdmin::footer([
    'police' => 'POL', 'police_url' => $regPayload,
])));
check('Footer links 传标量无 PHP Warning', noWarn(static fn () => (string) XfAdmin::footer(['links' => 'bad'])));
check('Footer groups 传标量无 PHP Warning', noWarn(static fn () => (string) XfAdmin::footer(['groups' => 'bad'])));

Assets::reset();
$regDash = (string) XfAdmin::ecommerceDashboard(['currency' => 'A&B']);
check('EcommerceDashboard 货币 A&B 不显示为 A&amp;B', str_contains($regDash, 'A\\u0026B')
    && ! str_contains($regDash, 'A\\u0026amp\\u0026B'));
check('EcommerceDashboard 图表配置仍经 HEX/HTML 转义输出', str_contains($regDash, 'data-xf-config="')
    && ! str_contains($regDash, '<script'));

$regErrBad = (string) XfAdmin::errorPage(['code' => '404"><script>x</script>']);
check('ErrorPage 非法 code 回落 404 且无脚本注入', str_contains($regErrBad, '404 - ') && ! str_contains($regErrBad, '<script>x'));
$regErrOk = (string) XfAdmin::errorPage(['code' => 500]);
check('ErrorPage 合法数字 code 保留', str_contains($regErrOk, '500 - '));

$regDefaults = static function (string $class): array {
    // PHP 8.1+ protected 方法可直接 invoke；无需（也已弃用）setAccessible()
    $ref = new ReflectionMethod($class, 'defaults');

    return (array) $ref->invoke((new ReflectionClass($class))->newInstanceWithoutConstructor());
};
$noCard = true;
foreach ([
    ErrorPage::class,
    Maintenance::class,
    ComingSoon::class,
] as $cls) {
    if (array_key_exists('card', $regDefaults($cls))) {
        $noCard = false;
    }
}
check('ErrorPage/Maintenance/ComingSoon 移除 card 死配置', $noCard);
check('FormValidation 移除 showBuiltin 死配置', ! array_key_exists('showBuiltin', $regDefaults(FormValidation::class)));

$regCfg = require __DIR__.'/../config/xfadmin.php';
check('config 含 captcha_url 默认键', array_key_exists('captcha_url', $regCfg) && $regCfg['captcha_url'] === null);
check('config/Page 主题注释修正为 classic/dark', (static function (): bool {
    $cfg = (string) file_get_contents(__DIR__.'/../config/xfadmin.php');
    $page = (string) file_get_contents(__DIR__.'/../src/Components/Layout/Page.php');

    return str_contains($cfg, 'skin=classic') && str_contains($cfg, 'menu.color=dark')
        && str_contains($page, 'skin=classic') && str_contains($page, 'menu.color=dark');
})());

$regJs = (string) file_get_contents(__DIR__.'/../resources/assets/js/xfadmin.js');
$regCss = (string) file_get_contents(__DIR__.'/../resources/assets/css/xfadmin.css');
check('弹窗 size 白名单生效（非法回落 lg）', str_contains($regJs, "var XF_DIALOG_SIZES = ['sm', 'lg', 'xl', 'fullscreen']")
    && str_contains($regJs, "return XF_DIALOG_SIZES.indexOf(value) >= 0 ? value : 'lg';"));
check('formDialog/pageDialog/dialog 尺寸均经 dialogSize 白名单', str_contains($regJs, "dialogSize(opts.size || 'lg')")
    && substr_count($regJs, 'dialogSize(opts.size)') >= 2);
check('confirm JSDoc 注释块已闭合', (static function () use ($regJs): bool {
    $p1 = strpos($regJs, '确认弹窗（全包唯一实现');
    $p2 = $p1 !== false ? strpos($regJs, '气泡卡片（Popover）确认', $p1) : false;
    $between = $p1 !== false && $p2 !== false ? substr($regJs, $p1, $p2 - $p1) : '';

    return $between !== '' && substr_count($between, '*/') === 1;
})());
check('hover 改用事件委托且无实例标记残留', ! str_contains($regJs, '__xfHoverBound')
    && str_contains($regJs, "document.addEventListener('mouseout'")
    && str_contains($regJs, 'xfHoverEl.contains'));
check('暗色模式固定列表格 hover/条纹高亮规则存在', str_contains($regCss, 'td:not(.xf-dt-sticky):not(:hover)')
    && str_contains($regCss, 'tr:hover > td:not(.xf-dt-sticky)')
    && str_contains($regCss, 'tr:nth-of-type(odd) > td:not(.xf-dt-sticky)'));
check('xfadmin.css 大括号配平', substr_count($regCss, '{') === substr_count($regCss, '}'));

/* ------------------------------------------------------------------ */
/* 10 项缺陷整改回归：固定列 / 空头像 / 订阅 / 搜索 / 代码块 / Toast / 健壮性 */
/* ------------------------------------------------------------------ */
$regJs2 = (string) file_get_contents(__DIR__.'/../resources/assets/js/xfadmin.js');
$dtSrc = (string) file_get_contents(__DIR__.'/../src/Components/Table/DataTable.php');

// 缺陷1/9：分组 / 空数据下固定列仍生效，colspan 行不加 sticky
check('固定列总列数取 DataTables API 而非 tbody 首行', str_contains($regJs2, 'total = api.columns().count();')
    && ! str_contains($regJs2, "var bodyRow = el.querySelector('tbody tr');"));
check('固定列总列数回退 thead 首行', str_contains($regJs2, 'total = headRow ? headRow.children.length : 0;'));
check('固定列量宽跳过 colspan 分组/详情行', str_contains($regJs2, 'if (isPlainRow(bodyRows[bi])) { measureRow = bodyRows[bi]; break; }'));
check('colspan 行整行不加 sticky', str_contains($regJs2, 'if (isSpanRow) return;'));

// 缺陷4：空头像不再破图
$regProfile = (string) XfAdmin::userProfile([]);
check('空头像不再输出 src="" 且用透明 GIF 占位', ! str_contains($regProfile, 'src=""')
    && str_contains($regProfile, 'data:image/gif;base64,'));
check('空头像文字首字母占位仍生效', str_contains((string) XfAdmin::userProfile(['text' => '陈']), '>陈<'));

// 缺陷5：订阅表单不再是死控件
$regSoonOn = (string) XfAdmin::comingSoon(['subscribe_url' => '/subscribe']);
check('订阅配置 URL 后表单有 action/method/name', str_contains($regSoonOn, 'action="/subscribe"')
    && str_contains($regSoonOn, 'method="post"') && str_contains($regSoonOn, 'name="email"'));
$regSoonOff = (string) XfAdmin::comingSoon([]);
check('未配置订阅地址时无死表单且有禁用说明', str_contains($regSoonOff, '订阅功能暂未开放')
    && str_contains($regSoonOff, 'disabled') && ! str_contains($regSoonOff, 'name="email"'));

// 缺陷6：单字段回车不再双请求
check('搜索按钮改为 type=submit', str_contains($dtSrc, '<button type="submit" class="btn btn-primary btn-search-submit"'));
check('自定义搜索不再绑定 keyup Enter', ! str_contains($regJs2, "e.key === 'Enter') applyCustomSearch()")
    && ! str_contains($regJs2, '// 回车即查'));
check('自定义搜索仅 submit 与 reset 两处调用', substr_count($regJs2, 'applyCustomSearch();') === 2
    && str_contains($regJs2, "_customSearchForm.addEventListener('submit', function (e) { e.preventDefault(); applyCustomSearch(); });"));

// 缺陷7：title 与 language 共存
$regCode = (string) XfAdmin::codeBlock(['code' => 'x', 'language' => 'php', 'title' => '示例']);
check('CodeBlock 标题与语言标签并存且互不吞掉', str_contains($regCode, 'xf-code-title">示例</span>')
    && str_contains($regCode, 'xf-code-lang">php</span>'));

// 缺陷8：关闭按钮按 variant 白名单
$regToastLight = (string) XfAdmin::toast(['variant' => 'warning', 'body' => 'x']);
check('Toast warning 用深色关闭按钮', str_contains($regToastLight, 'btn-close me-2 m-auto')
    && ! str_contains($regToastLight, 'btn-close-white'));
$regToastDark = (string) XfAdmin::toast(['variant' => 'danger', 'body' => 'x']);
check('Toast danger 用白色关闭按钮', str_contains($regToastDark, 'btn-close btn-close-white'));
check('JS Toast 关闭按钮按 variant 白名单', str_contains($regJs2, "var lightToastVariants = ['light', 'warning'];"));

// 缺陷2/3：ECharts 主题重建与 destroy 清理统一真相源
check('ECharts 主题重建实例写回 meta 真相源', str_contains($regJs2, 'm.inst = inst;')
    && str_contains($regJs2, "if (m.inst && typeof m.inst.dispose === 'function') m.inst.dispose();"));
check('ECharts resize 镜像由 meta 统一重建', str_contains($regJs2, 'window.__xfEcharts = (window.__xfEchartsMeta || []).map('));
check('ECharts destroy 钩子基于 meta 摘除登记并同步镜像', str_contains($regJs2, 'window.__xfEchartsMeta.filter(function (m) { return !m || m.el !== el; })'));
check('destroy.dt 监听仅注册一次且 sticky 清理不受 RO 条件限制',
    preg_match("/addEventListener\('destroy\.dt'[\s\S]{0,600}\{ once: true \}\)/", $regJs2) === 1
    && strpos($regJs2, 'XFAdmin.destroyTableSticky(el);') < strpos($regJs2, "if ('ResizeObserver' in window)"));

// 缺陷10：arrayOpt / scalarOpt 守卫
check('arrayOpt/scalarOpt 助手已加入 Component 基类', (static function (): bool {
    $c = new ReflectionClass(Component::class);

    return $c->hasMethod('arrayOpt') && $c->hasMethod('scalarOpt');
})());
check('四个代表点数组/标量误传均无 PHP Warning', noWarn(static function (): void {
    (string) XfAdmin::userProfile(['name' => ['x'], 'stats' => 'bad']);
    (string) XfAdmin::select(['name' => ['x'], 'groups' => 'bad']);
    (string) XfAdmin::check(['label' => ['x'], 'options' => 'bad']);
    (string) XfAdmin::icon(['name' => ['x'], 'title' => ['y']]);
}));

/* ------------------------------------------------------------------ */
/* 站点图标：三套完整文档组件默认统一使用项目 /favicon.ico */
/* ------------------------------------------------------------------ */
$favPage = (string) XfAdmin::page(['title' => 'favicon', 'content' => 'x', 'customizer' => false]);
check('Page 默认图标为项目 /favicon.ico', str_contains($favPage, 'rel="shortcut icon" href="/favicon.ico"')
    && ! str_contains($favPage, '/zxf/xfadmin/images/favicon.ico'));
$favAuth = (string) XfAdmin::authPage(['title' => 'sign-in']);
check('AuthPage 默认图标为项目 /favicon.ico', str_contains($favAuth, 'rel="shortcut icon" href="/favicon.ico"'));
$favLock = (string) XfAdmin::lockScreen(['heading' => 'locked']);
check('LockScreen 默认图标为项目 /favicon.ico', str_contains($favLock, 'rel="shortcut icon" href="/favicon.ico"'));
$favCustom = (string) XfAdmin::page(['favicon' => '/brand/favicon.ico', 'content' => 'x', 'customizer' => false]);
check('favicon 参数可覆盖为项目内其它路径', str_contains($favCustom, 'rel="shortcut icon" href="/brand/favicon.ico"'));
$favOff = (string) XfAdmin::page(['favicon' => false, 'content' => 'x', 'customizer' => false]);
check('favicon=false 关闭图标 link', ! str_contains($favOff, 'rel="shortcut icon"'));
$favLegacy = (string) XfAdmin::page(['favicon' => 'favicon.ico', 'content' => 'x', 'customizer' => false]);
check('相对路径继续按包内 images/ 资源解析', preg_match('#rel="shortcut icon" href="/zxf/xfadmin/images/favicon\.ico\?v=#', $favLegacy) === 1);
$favEvil = (string) XfAdmin::page(['favicon' => 'javascript:alert(1)', 'content' => 'x', 'customizer' => false]);
check('危险协议图标回退项目默认', str_contains($favEvil, 'rel="shortcut icon" href="/favicon.ico"')
    && ! str_contains($favEvil, 'javascript:'));
check('favicon 误传数组不产生 PHP Warning 且回退默认', noWarn(static function (): void {
    $html = (string) XfAdmin::page(['favicon' => ['x'], 'content' => 'y', 'customizer' => false]);
    if (! str_contains($html, 'rel="shortcut icon" href="/favicon.ico"')) {
        throw new RuntimeException('favicon 非法类型未回退默认');
    }
}));

/* ------------------------------------------------------------------ */
/* v1.0.4 深度加固：标量误传 / 注入 / 请求与回调契约 */
/* ------------------------------------------------------------------ */
check('常见标量配置误传数组/对象不再触发 PHP Warning', noWarn(static function (): void {
    (string) XfAdmin::raw(['js' => ['x'], 'css' => ['y'], 'html' => 'x']);
    (string) XfAdmin::videoEmbed(['src' => ['x'], 'title' => ['y']]);
    (string) XfAdmin::videoPlayer(['src' => ['x'], 'title' => ['y']]);
    (string) XfAdmin::breadcrumb(['items' => [], 'divider' => ['x']]);
    (string) XfAdmin::toast(['body' => 'x', 'delay' => ['x']]);
    (string) XfAdmin::button(['text' => 'x', 'label' => ['x'], 'icon_only' => true]);
    (string) XfAdmin::switch(['label' => 'x', 'value' => ['x']]);
    (string) XfAdmin::icon(['lib' => 'lucide', 'name' => ['x']]);
    (string) XfAdmin::media(['image' => ['x'], 'title' => ['y']]);
    (string) XfAdmin::divider(['text' => ['x'], 'icon' => ['y']]);
    (string) XfAdmin::dataSourceSwitcher(['prefix' => ['x'], 'sections' => []]);
    (string) XfAdmin::filterBar(['class' => ['x'], 'fields' => []]);
    (string) XfAdmin::actionBar(['class' => ['x'], 'buttons' => []]);
}));
$hardVideo = (string) XfAdmin::videoEmbed(['src' => 'https://www.youtube.com/embed/abc', 'title' => '演示视频']);
check('iframe 视频具备可访问名称 title', str_contains($hardVideo, '<iframe title="演示视频"'));
$hardDivider = (string) XfAdmin::breadcrumb(['items' => [['text' => 'A']], 'divider' => "' onmouseover=alert(1)"]);
check('面包屑分隔符 CSS 注入被净化', ! str_contains($hardDivider, 'onmouseover')
    && str_contains($hardDivider, '--bs-breadcrumb-divider: &#039;&gt;&#039;;'));
$hardLucide = (string) XfAdmin::icon(['lib' => 'lucide', 'name' => 'settings" onmouseover="alert(1)']);
check('lucide 图标名注入被拦截', ! str_contains($hardLucide, 'onmouseover'));
check('多实例内联脚本 key 按 id 隔离', (static function (): bool {
    $src1 = (string) file_get_contents(__DIR__.'/../src/Components/UI/CommandPalette.php');
    $src2 = (string) file_get_contents(__DIR__.'/../src/Components/UI/DropzoneUpload.php');

    return str_contains($src1, "'command-palette-'.\$id")
        && str_contains($src2, "'xf-dropzone-init-'.\$id")
        && str_contains($src1, 'JSON_HEX_APOS | JSON_HEX_QUOT')
        && str_contains($src2, 'JSON_HEX_APOS | JSON_HEX_QUOT');
})());
$hardJs = (string) file_get_contents(__DIR__.'/../resources/assets/js/xfadmin.js');
check('JS URL/跳转白名单与同源请求入口已落地', str_contains($hardJs, 'function safeRedirect(value)')
    && str_contains($hardJs, 'var requestUrl = safeRedirect(url);')
    && str_contains($hardJs, 'var redirectUrl = safeRedirect(data.url);')
    && substr_count($hardJs, 'fetch(') <= 2);
check('拖拽上传调用已注册回调而非注册函数', str_contains($hardJs, 'var handler = XFAdmin.uploadHandlers[cfg.id];')
    && str_contains($hardJs, 'handler(res.data, file);'));
check('渲染器 variant/图标进入 class 前经过白名单', str_contains($hardJs, 'var XF_VARIANTS = [')
    && str_contains($hardJs, 'safeToken(opts.variant')
    && str_contains($hardJs, 'XFAdmin.iconClass(cfg.map[d])'));

/* ------------------------------------------------------------------ */
/* 全组件配置类型误传 fuzz：每个选项传数组 / stdClass / 字符串均不得产生 PHP 告警或抛错 */
/* ------------------------------------------------------------------ */
$fuzzWarnings = [];
$fuzzThrows = [];
$fuzzHandler = static function (int $no, string $str, string $file, int $line) use (&$fuzzWarnings): bool {
    $fuzzWarnings[] = $str.' @ '.basename($file).':'.$line;

    return true;
};
set_error_handler($fuzzHandler, E_WARNING | E_NOTICE | E_DEPRECATED | E_USER_WARNING);
try {
    foreach (XfAdmin::componentList() as $fuzzAlias => $fuzzClass) {
        try {
            $rClass = new ReflectionClass($fuzzClass);
            $rObj = $rClass->newInstanceWithoutConstructor();
            $fuzzDefaults = $rClass->getMethod('defaults')->invoke($rObj);
        } catch (Throwable $e) {
            continue;
        }
        foreach ([
            'array' => array_map(static fn () => ['payload'], $fuzzDefaults),
            'object' => array_map(static fn () => (object) ['payload' => 1], $fuzzDefaults),
            'string' => array_map(static fn () => 'payload', $fuzzDefaults),
        ] as $kind => $payload) {
            if ($payload === []) {
                continue;
            }
            try {
                Assets::reset();
                (string) $fuzzClass::make($payload);
            } catch (Throwable $e) {
                $fuzzThrows[] = "[{$kind}] {$fuzzAlias}: ".$e->getMessage();
            }
        }
    }
} finally {
    restore_error_handler();
}
check('全组件选项误传数组/对象/字符串不产生 PHP 告警', $fuzzWarnings === [],
    implode(' | ', array_slice(array_unique($fuzzWarnings), 0, 5)));
check('全组件选项误传数组/对象/字符串不抛异常', $fuzzThrows === [],
    implode(' | ', array_slice(array_unique($fuzzThrows), 0, 5)));

/* Component::raw() 对不可字符串化对象（stdClass）不再抛 Error，回退 JSON 文本 */
check('raw() 不可字符串化对象回退 JSON 不再抛 Error', noWarn(static function (): void {
    $html = (string) XfAdmin::card(['body' => (object) ['foo' => 'bar']]);
    if (! str_contains($html, 'foo')) {
        throw new RuntimeException('raw 未输出对象内容');
    }
}));

/* stringOpt / intOpt / floatOpt 安全读取助手 */
check('stringOpt/intOpt/floatOpt 非法类型回退默认值', noWarn(static function (): void {
    $probe = new class(['name' => ['x'], 'count' => ['y'], 'ratio' => ['z']]) extends Component
    {
        protected function html(): string
        {
            return $this->stringOpt('name', 'fallback')
                .'|'.$this->intOpt('count', 7)
                .'|'.$this->floatOpt('ratio', 1.5);
        }
    };
    if ((string) $probe !== 'fallback|7|1.5') {
        throw new RuntimeException('安全读取助手回退值不符: '.(string) $probe);
    }
}));

/* ------------------------------------------------------------------ */
/* Laravel / ThinkPHP 集成增强（无框架环境下用鸭子类型验证） */
/* ------------------------------------------------------------------ */
check('校验解析器：字段错误首条/全部 + 无错误空串', (static function (): bool {
    XfAdmin::setValidationResolver(static fn (string $field): array => $field === 'email'
        ? ['邮箱格式不正确', '第二条']
        : []);
    $ok = XfAdmin::validationError('email') === '邮箱格式不正确'
        && count(XfAdmin::validationErrors('email')) === 2
        && XfAdmin::validationError('other') === '';
    XfAdmin::setValidationResolver(static fn (string $field): array => []);
    XfAdmin::setValidationResolver(static fn (string $field): array => []);

    return $ok;
})());

check('BladeHelpers::error 输出已转义字段错误，无错返回空串', (static function (): bool {
    XfAdmin::setValidationResolver(static fn (string $field): array => $field === 'email'
        ? ['<b>邮箱格式不正确</b>']
        : []);
    $html = BladeHelpers::error('email');
    $empty = BladeHelpers::error('other');
    XfAdmin::setValidationResolver(static fn (string $field): array => []);

    return str_contains($html, '&lt;b&gt;邮箱格式不正确&lt;/b&gt;')
        && ! str_contains($html, '<b>')
        && $empty === '';
})());

check('BladeHelpers::old 默认值转义输出', str_contains(BladeHelpers::old('n', '<x>'), '&lt;x&gt;'));

check('dataResponseFromPaginator：分页器 → DataTables 协议（draw/total/data/transform）', (static function (): bool {
    $paginator = new class
    {
        public function items(): array
        {
            return [['id' => 1, 'name' => 'A'], ['id' => 2, 'name' => 'B']];
        }

        public function total(): int
        {
            return 42;
        }
    };
    $response = XfAdmin::dataResponseFromPaginator($paginator, ['draw' => '3'], [
        'transform' => static fn (array $row): array => $row + ['extra' => 'x'],
    ]);

    return $response['draw'] === 3
        && $response['recordsTotal'] === 42
        && $response['recordsFiltered'] === 42
        && count($response['data']) === 2
        && $response['data'][0]['extra'] === 'x';
})());

check('dataResponseFromPaginator：缺失 items() 的分页器安全降级', (static function (): bool {
    $paginator = new class
    {
        public function total(): int
        {
            return 0;
        }
    };
    $response = XfAdmin::dataResponseFromPaginator($paginator, []);

    return $response['data'] === [] && $response['recordsTotal'] === 0 && $response['draw'] === 1;
})());

/* ------------------------------------------------------------------ */
/* 组件扩展：formErrorSummary / trendBadge / keyValueList / statTile / resultPage */
/* ------------------------------------------------------------------ */
check('formErrorSummary：显式 errors 输出汇总并转义', (static function (): bool {
    $html = (string) XfAdmin::formErrorSummary(['errors' => [
        'email' => ['<b>邮箱格式不正确</b>'],
        'name' => '姓名为必填',
    ]]);

    return str_contains($html, 'role="alert"')
        && str_contains($html, '&lt;b&gt;邮箱格式不正确&lt;/b&gt;')
        && ! str_contains($html, '<b>邮箱')
        && str_contains($html, '姓名为必填');
})());
check('formErrorSummary：未传 errors 从校验解析器读取指定 fields', (static function (): bool {
    XfAdmin::setValidationResolver(static fn (string $field): array => $field === 'email' ? ['邮箱必填'] : []);
    $html = (string) XfAdmin::formErrorSummary(['fields' => ['email', 'name']]);
    XfAdmin::setValidationResolver(static fn (string $field): array => []);

    return str_contains($html, '邮箱必填');
})());
check('formErrorSummary：无错误返回空串', (string) XfAdmin::formErrorSummary(['errors' => []]) === '');
check('trendBadge：正/负/零三种方向与语义色', (static function (): bool {
    $up = (string) XfAdmin::trendBadge(['value' => 12.5]);
    $down = (string) XfAdmin::trendBadge(['value' => -3.2]);
    $flat = (string) XfAdmin::trendBadge(['value' => 0]);
    $cost = (string) XfAdmin::trendBadge(['value' => 5, 'up_is_good' => false]);

    return str_contains($up, 'bg-success-subtle') && str_contains($up, '+12.5%')
        && str_contains($down, 'bg-danger-subtle') && str_contains($down, '-3.2%')
        && str_contains($flat, 'bg-secondary-subtle')
        && str_contains($cost, 'bg-danger-subtle');
})());
check('keyValueList：空值占位 + 徽标 + 标签转义', (static function (): bool {
    $html = (string) XfAdmin::keyValueList(['items' => [
        ['label' => '<script>x</script>', 'value' => 'ORD-1'],
        ['label' => '备注', 'value' => null],
        ['label' => '状态', 'value' => '已支付', 'badge' => 'success'],
    ]]);

    return str_contains($html, '&lt;script&gt;x&lt;/script&gt;')
        && ! str_contains($html, '<script>x</script>')
        && str_contains($html, '—')
        && str_contains($html, 'bg-success-subtle');
})());
check('statTile：数值 + 标签 + 趋势徽标 + 图标白名单', (static function (): bool {
    $html = (string) XfAdmin::statTile([
        'label' => '待处理',
        'value' => 128,
        'icon' => 'ti ti-clock',
        'variant' => 'warning',
        'trend' => 8.5,
    ]);

    return str_contains($html, 'xf-stat-tile')
        && str_contains($html, '128')
        && str_contains($html, '待处理')
        && str_contains($html, 'ti-clock')
        && str_contains($html, 'bg-success-subtle');
})());
check('resultPage：状态语义 + 详情 + 操作按钮（危险 URL 被拦截）', (static function (): bool {
    $html = (string) XfAdmin::resultPage([
        'status' => 'success',
        'title' => '提交成功',
        'details' => [['label' => '订单号', 'value' => 'ORD-1']],
        'actions' => [
            ['text' => '返回列表', 'url' => '/admin/orders'],
            ['text' => '危险', 'url' => 'javascript:alert(1)'],
        ],
    ]);

    return str_contains($html, 'xf-result')
        && str_contains($html, '提交成功')
        && str_contains($html, 'ORD-1')
        && str_contains($html, 'href="/admin/orders"')
        && ! str_contains($html, 'javascript:');
})());
check('新组件均已注册且可实例化', (static function (): bool {
    foreach (['formErrorSummary', 'trendBadge', 'keyValueList', 'statTile', 'resultPage'] as $alias) {
        if (! XfAdmin::has($alias) || ! (XfAdmin::component($alias) instanceof Component)) {
            return false;
        }
    }

    return true;
})());

echo PHP_EOL.($fail === 0 ? 'ALL REGRESSION PASSED' : "{$fail} FAILED").PHP_EOL;
exit($fail === 0 ? 0 : 1);
