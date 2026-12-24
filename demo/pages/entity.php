<?php

declare(strict_types=1);

use zxf\XfAdmin\Components\Actions\Action;
use zxf\XfAdmin\Support\DemoMenu;
use zxf\XfAdmin\XfAdmin;

/**
 * 实体详情组合模板（Backpack Show / Filament View 页范式）
 *
 * 集中演示：EntityHeader + SplitButton + TreeList + Footer 链接组
 * 与增强后的顶栏搜索（Ctrl+K / xf:topbar-search 联动 DataTable）。
 */
$tools = DemoMenu::topbarTools('#!');

$tree = [
    [
        'id' => 1, 'label' => '总部', 'icon' => 'ti ti-building', 'badge' => '3',
        'children' => [
            ['id' => 2, 'label' => '研发中心', 'icon' => 'ti ti-code', 'url' => '#!'],
            ['id' => 3, 'label' => '产品设计部', 'icon' => 'ti ti-palette', 'url' => '#!'],
            ['id' => 4, 'label' => '测试与质量部', 'icon' => 'ti ti-shield-check', 'disabled' => true],
        ],
    ],
    [
        'id' => 5, 'label' => '区域分公司', 'icon' => 'ti ti-map-pin', 'expanded' => true,
        'children' => [
            ['id' => 6, 'label' => '华南分公司', 'url' => '#!'],
            ['id' => 7, 'label' => '华东分公司', 'url' => '#!'],
        ],
    ],
];

$actions = [
    Action::make('保存')->variant('primary')->url('#!'),
    Action::make('保存并继续编辑')->variant('soft-primary')->url('#!'),
    ['divider' => true],
    Action::make('归档')->variant('warning')->post('/api/demo/archive')->confirm('确认归档该实体？'),
    Action::make('删除')->variant('danger')->post('/api/demo/delete')->confirm('删除后不可恢复，确认继续？'),
];

echo XfAdmin::page([
    'title' => '实体详情模板 - XfAdmin Demo',
    'current_url' => '/entity',
    'menu' => $menu,
    'topbar' => [
        'search' => true,
        'search_placeholder' => '搜索页面...（Ctrl+K）',
        'search_action' => '/entity',
        'search_hotkey' => 'Ctrl+K',
        'languages' => $tools['languages'],
        'notifications' => $tools['notifications'],
        'messages' => $tools['messages'],
        'user' => $user,
    ],
    'page_title' => false,
    'footer' => [
        'text' => '© '.date('Y').' XfAdmin · 实体详情组合模板',
        'divider' => true,
        'links' => [
            ['label' => '组件文档', 'url' => '/widgets'],
            ['label' => '表格示例', 'url' => '/tables'],
            ['label' => '返回首页', 'url' => '/'],
        ],
        'groups' => [
            ['title' => '产品', 'items' => [
                ['label' => '仪表盘', 'url' => '/'],
                ['label' => '表格与数据', 'url' => '/tables'],
                ['label' => '表单', 'url' => '/forms'],
            ]],
            ['title' => '资源', 'items' => [
                ['label' => '图表', 'url' => '/charts'],
                ['label' => '顶部导航', 'url' => '/topnav'],
                ['label' => '落地页', 'url' => '/landing'],
            ]],
            ['title' => '支持', 'items' => [
                ['label' => '组件展示', 'url' => '/widgets'],
                ['label' => '业务应用', 'url' => '/apps'],
            ]],
        ],
    ],
    'content' => [
        XfAdmin::entityHeader([
            'title' => '组织架构 · 总部',
            'subtitle' => '编号 ORG-2026-001 · 最近更新于今天 10:24',
            'icon' => 'ti ti-building-skyscraper',
            'back_url' => '/',
            'breadcrumb' => [
                ['text' => '首页', 'url' => '/'],
                ['text' => '组织架构', 'url' => '/entity'],
                ['text' => '总部'],
            ],
            'status' => ['text' => '启用中', 'type' => 'success', 'dot' => true],
            'badges' => [
                ['text' => '核心部门', 'type' => 'info'],
            ],
            'meta' => [
                ['label' => '负责人', 'value' => '张三'],
                ['label' => '成员数', 'value' => '128'],
                ['label' => '创建时间', 'value' => '2026-01-08'],
            ],
            'actions' => $actions,
        ]),

        XfAdmin::row(['gutter' => 3, 'cols' => [
            ['width' => ['lg' => 5], 'content' => XfAdmin::card([
                'title' => '部门树（TreeList）',
                'title_tag' => 'h5',
                'body' => XfAdmin::treeList([
                    'items' => $tree,
                    'name' => 'dept_ids[]',
                    'value' => [2, 6],
                ]),
                'footer' => '<small class="text-muted">支持展开折叠、方向键导航与复选框父子级联。</small>',
            ])],
            ['width' => ['lg' => 7], 'content' => [
                XfAdmin::card([
                    'title' => '分体动作按钮（SplitButton）',
                    'title_tag' => 'h5',
                    'body' => '<div class="d-flex flex-wrap gap-3 align-items-center">'
                        .XfAdmin::splitButton(['text' => '批量发布', 'variant' => 'primary', 'href' => '#!', 'actions' => $actions])
                        .XfAdmin::splitButton(['text' => '更多管理', 'variant' => 'soft-secondary', 'actions' => $actions])
                        .'</div>',
                ]),
                XfAdmin::card([
                    'title' => '增强页脚与顶栏搜索',
                    'title_tag' => 'h5',
                    'body' => '<p class="mb-0 text-muted">按 <kbd>Ctrl+K</kbd> 可唤起顶部搜索；提交后走 <code>xf:topbar-search</code> 或指定 action。'
                        .'页脚链接组按可用宽度自适应列数，移动端完整展示导航与 Schema 子组件。</p>',
                ]),
            ]],
        ]]),
    ],
]);
