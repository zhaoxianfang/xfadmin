<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table;

use zxf\XfAdmin\Support\Html;

/**
 * Data Table
 *
 * 由 xfadmin 组件系统注册，封装对应 INSPINIA 后台模板的 UI / 业务 / 布局单元。
 */ class DataTable extends Table
{
    /**
     * 快捷渲染器列键（列定义中出现即转为 render 配置）。
     *
     * 与前端 xfadmin.js 的 XFAdmin.cellRenderers 注册表保持「双向对齐」：
     * 凡前端有实现的渲染器，此处均提供快捷写法（列定义写 `'money' => [...]` 等价 `'render' => 'money'`），
     * 使开发者无需记忆两套清单。特殊项除外：
     *   - actions / buttons：由列级 `actions` 键独立处理（见 columnRender）；
     *   - text：为前端兜底渲染器，不作为快捷写法（避免误伤同名业务列键）。
     * 新增前端渲染器时，务必同步追加到此处并在 docs/04-advanced-guide/13-cell-renderers.md 登记。
     */
    protected const RENDER_SHORTCUTS = [
        // 交互 / 状态
        'switch', 'toggle', 'copy', 'copyBtn', 'status', 'statusPill', 'priority', 'badge',
        'dropdown', 'bool',
        // 文本 / 富文本
        'tags', 'tagInput', 'truncate', 'code', 'json', 'rich', 'tooltip', 'popover',
        // 数值 / 进度 / 图表
        'progress', 'progressBar', 'progressSteps', 'rate', 'percent', 'money', 'number',
        'currency', 'miniBar', 'sparkbar', 'sparkline', 'heatmap', 'ranking', 'gradient',
        'duration', 'trend', 'rating',
        // 媒体 / 头像 / 用户
        'color', 'image', 'images', 'avatar', 'avatarGroup', 'avatarStack', 'user', 'qr',
        // 链接 / 跳转（page：单元格变可点击链接，弹窗加载后端页面，URL 支持 {字段} 占位）
        'link', 'linkBtn', 'page', 'url', 'email', 'phone',
        // 时间 / 枚举 / 时间线
        'datetime', 'enum', 'timeline', 'ip',
        // 可编辑 / 富媒体单元格
        'input', 'select', 'icon', 'file', 'filesize',
    ];

    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return array_replace(parent::defaults(), [
            // 与 INSPINIA 后台模板保持一致的表格外观：
            // 模板中所有 DataTable 均为 `table table-striped dt-responsive align-middle mb-0`
            // 且表头为 `<thead class="thead-sm text-uppercase fs-xxs">`。
            // 此前本组件默认输出裸 `table`，导致演示系统的用户列表等表格
            // 无斑马纹、无垂直居中、表头字号/字重与模板明显不同。
            'striped' => true,
            'align_middle' => true,
            'head_variant' => null,     // 保留 table-light/dark 语义；模板风格表头见 head_class
            'head_class' => 'thead-sm text-uppercase fs-xxs',
            'ajax' => null,
            'server_side' => false,
            'method' => 'GET',    // 服务端数据请求方式（POST 可规避 URL 长度限制/WAF）
            'searching' => false,   // 默认关闭内置搜索，改用自定义搜索表单
            'ordering' => true,
            'paging' => true,
            'info' => true,
            'processing' => true,    // 默认显示加载处理提示
            'page_length' => 10,
            'length_menu' => [10, 15, 20, 25, 50],  // 标准每页条数菜单
            'show_custom_search' => true,   // 兼容项：等价 search=true（true=按列自动生成；数组=自定义字段；false=关闭）
            'search' => null,     // 统一搜索开关：true=按列自动生成；数组=自定义字段列表；false=完全关闭搜索面板
            'search_fields' => [],     // 自定义搜索字段：[['data'=>'字段名','label'=>'标题','type'=>'text|select|number|date|daterange','options'=>[],'placeholder'=>'','operate'=>'like']]，留空则按 searchable 业务列自动生成
            'search_expand' => false,   // 搜索面板是否默认展开（false=折叠，点击「搜索」按钮展开）
            'search_panel_position' => null,  // 内置搜索框位置（null=不输出；'topEnd'=与按钮同排右侧）
            'quick_filters' => [],      // 快捷筛选标签（参照 FastAdmin 状态切换）：
                                        // [['label'=>'全部','value'=>''], ['label'=>'启用','name'=>'status','value'=>'1','variant'=>'success']]
                                        // 省略 name 时默认取 search_quick_name（默认 status）
            'row_detail' => null,    // 行详情展开 callback / 列名（null=不启用）
            'show_header_btn' => null,    // 表头按钮区域 ['create'=>'/url','refresh'=>true,'search'=>true]
            'created_row' => null,    // createdRow 回调（JS 函数名/全局函数引用）
            'draw_callback' => null,    // drawCallback 全局函数名
            'buttons' => [],
            'select' => false,
            'fixed_header' => false,
            'responsive' => false,  // 默认关闭响应式折叠（避免列被收进 child 子行），依赖 scrollX 水平滚动处理溢出列；row_detail 启用时仍互斥
            'column_filters' => false,
            'order' => [],       // [[0, 'asc']]
            'language' => null,     // DataTables 语言包配置数组（缺省内置中文）
            'row_id' => null,     // 行 id 字段
            'row_url' => null,     // 整行点击跳转 URL（支持 {id} 占位符，如 '/admin/app/{module}/{page}/detail/{id}'）
            'auto_width' => null,
            'scroll_x' => true,     // 默认启用横向滚动，溢出列通过滚动条展示（scroll_x=false 可关闭）
            'fixed_columns' => null,     // 固定列：true=左1列；['left'=>2,'right'=>1]；['indexes'=>[列索引=>'left'|'right']]（自动开启横向滚动）
            'auto_fix_actions' => true,  // 自动把「操作列」固定到表格最右侧（精确定位索引，显式 fixed_columns 声明优先）
            'filter_bar' => [],       // 过滤工具栏（服务端模式自动拼接查询参数并重载）
            'filter_auto' => false,    // 过滤工具栏是否即改即查（默认点击“搜索”按钮才发起请求）
            'filter_all' => false,    // 是否依据 columns 自动生成「全部列」筛选控件（按字段类型推断：文本/下拉/日期区间）
            'create' => null,     // 「新增」弹窗按钮：'/xx/create' 或 ['page'=>..,'label'=>..,'title'=>..,'size'=>..,'frame'=>..,'icon'=>..,'class'=>..]
            'density' => null,     // 行间距密度：comfortable（宽松）| default（标准，默认）| compact（紧凑）
            'options' => [],
        ]);
    }

    /**
     * assets（protected实例方法）
     *
     * @return array result
     */
    protected function assets(): array
    {
        $assets = ['datatables'];
        // buttons 与 export 中任一处包含 pdf 即加载 pdfmake 资源（excel 依赖的 jszip 已在基础组）
        $export = $this->get('export');
        $allBtns = array_merge(
            (array) $this->get('buttons', []),
            $export === true ? ['pdf'] : (is_array($export) ? $export : [])
        );
        foreach ($allBtns as $btn) {
            if ((is_string($btn) ? $btn : ($btn['extend'] ?? '')) === 'pdf') {
                $assets[] = 'datatables-pdf';
            }
        }
        // 过滤工具栏含多选/select2 控件时加载 select2（多选交互体验更好）
        foreach ((array) $this->get('filter_bar', []) as $c) {
            if (is_array($c) && (! empty($c['multiple']) || ($c['type'] ?? '') === 'select2')) {
                $assets[] = 'select2';
                break;
            }
        }
        // 二维码渲染器按需依赖 qrcode 库
        foreach ((array) $this->get('columns', []) as $col) {
            if (! is_array($col)) {
                continue;
            }
            $r = $this->columnRender($col);
            if ($r && ($r['type'] ?? null) === 'qr') {
                $assets[] = 'qrcode';
                break;
            }
        }

        return $assets;
    }

    /**
     * 归一化动作项：Action 对象转为前端配置数组，并按权限/可见性过滤
     *
     * 权限判定统一走 Action::passes()，因此以下三种写法等价：
     *   Action::make('删除')->authorize(fn () => $can)
     *   ['label' => '删除', 'can' => fn () => $can]
     *   ['label' => '删除', 'visible' => $can]
     * 服务端已过滤的动作不会下发到前端配置，避免泄露权限信息。
     * 同时剔除 can/authorize/visible 等判定键，保证产物可 json_encode。
     *
     * @param  array<int, mixed>  $actions  数组或 Action 实例混合列表
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeActions(array $actions): array
    {
        $items = [];
        foreach (array_values($actions) as $action) {
            if ($action instanceof \zxf\XfAdmin\Components\Actions\Action) {
                if (! $action->shouldRender()) {
                    continue;
                }
                $items[] = $action->jsonSerialize();
            } elseif (is_array($action)) {
                $allowed = true;
                foreach (['can', 'authorize', 'visible'] as $gateKey) {
                    if (array_key_exists($gateKey, $action) && ! \zxf\XfAdmin\Components\Actions\Action::passes($action[$gateKey])) {
                        $allowed = false;
                        break;
                    }
                }
                if (! $allowed) {
                    continue;
                }
                unset($action['can'], $action['authorize'], $action['visible']);
                // 归一化文字键：数组项常用 text，前端渲染器读 label
                if (! isset($action['label']) && isset($action['text']) && is_scalar($action['text'])) {
                    $action['label'] = (string) $action['text'];
                }
                $items[] = $action;
            }
        }

        return $items;
    }

    /** 解析单列的 xfRender 配置（render / actions / 快捷键） */
    protected function columnRender(array $col): ?array
    {
        // 行操作栏：兼容数组配置与 Action 对象（Filament/Backpack 风格）
        if (isset($col['actions']) && is_array($col['actions'])) {
            return ['type' => 'actions', 'items' => $this->normalizeActions($col['actions'])];
        }
        // 显式 render：仅接受「前端渲染类型字符串」或「前端渲染配置数组」。
        // ⚠️ 服务端渲染闭包应放在 format 键（由 DataTableService 在服务端应用），绝不可放在 render：
        // 若误传 Closure / 对象，此处降级为普通文本列（返回 null）而非 (string) 强转，
        // 避免 "Object of class Closure could not be converted to string" 致命错误扩散到所有调用方。
        if (isset($col['render'])) {
            if (is_array($col['render'])) {
                return $col['render'] + ['type' => 'text'];
            }
            if (is_string($col['render'])) {
                return ['type' => $col['render']];
            }

            return null;
        }
        // 快捷键：'switch' => '/url'、'copy' => true、'tags' => true ...
        foreach (self::RENDER_SHORTCUTS as $key) {
            if (isset($col[$key]) && $col[$key] !== false) {
                $cfg = ['type' => $key];
                if (is_string($col[$key])) {
                    $cfg['url'] = $col[$key];
                } elseif (is_array($col[$key])) {
                    $cfg += $col[$key];
                }

                return $cfg;
            }
        }

        return null;
    }

    /**
     * 归一化固定列配置，统一产出前端可消费的 {left:int,right:int,indexes:{列索引=>'left'|'right'}} 结构。
     *
     * 支持三种写法（可组合）：
     *  1. 连续列（兼容历史）：['left'=>2,'right'=>1] 或 true（等价 left=1），数字表示「前 N 列 / 后 N 列」；
     *  2. 精确列索引：['indexes'=>[0,3,5]] 固定指定索引列到左侧，或 ['indexes'=>{'0'=>'left','5'=>'right'}] 逐列指定方向；
     *  3. 按数据字段名：['fields'=>['id','title']] 固定指定数据列到左侧（按 columns 顺序解析为索引）。
     * 三种写法可同时出现，最终结果合并去重；方向以 indexes 显式声明优先，其次 fields，再回落到 left/right 连续规则。
     *
     * @param  mixed  $fixedCols  fixed_columns 原始配置
     * @param  array<int,array<string,mixed>>  $columns  已含辅助列的最终列定义
     * @return array{left:int,right:int,indexes:array<int,string>}|null
     */
    protected function normalizeFixedColumns(mixed $fixedCols, array $columns): ?array
    {
        $total = count($columns);
        if ($fixedCols === true) {
            $fixedCols = ['left' => 1];
        }
        if (! is_array($fixedCols) || $fixedCols === []) {
            return null;
        }

        $left = max(0, min($total, (int) ($fixedCols['left'] ?? 0)));
        $right = max(0, min($total, (int) ($fixedCols['right'] ?? 0)));
        /** @var array<int,string> $indexes 列索引 => 方向 */
        $indexes = [];

        // 写法 2：精确列索引
        if (! empty($fixedCols['indexes']) && is_array($fixedCols['indexes'])) {
            foreach ($fixedCols['indexes'] as $key => $dir) {
                if (is_int($key) && is_string($dir)) {
                    // {'0'=>'left','5'=>'right'} 形式
                    $idx = (int) $key;
                    $side = in_array($dir, ['left', 'right'], true) ? $dir : 'left';
                } else {
                    // [0,3,5] 形式：默认左侧
                    $idx = (int) $dir;
                    $side = 'left';
                }
                if ($idx >= 0 && $idx < $total) {
                    $indexes[$idx] = $side;
                }
            }
        }

        // 写法 3：按数据字段名映射为列索引
        if (! empty($fixedCols['fields']) && is_array($fixedCols['fields'])) {
            foreach ($fixedCols['fields'] as $field) {
                if (! is_string($field)) {
                    continue;
                }
                foreach ($columns as $idx => $col) {
                    if (($col['key'] ?? null) === $field) {
                        $indexes[$idx] = 'left';

                        break;
                    }
                }
            }
        }

        // 连续列规则转为索引（不覆盖已显式声明的列）
        for ($n = 0; $n < $left; $n++) {
            $indexes[$n] ??= 'left';
        }
        for ($n = 0; $n < $right; $n++) {
            $ci = $total - 1 - $n;
            if ($ci >= 0) {
                $indexes[$ci] ??= 'right';
            }
        }
        ksort($indexes);

        return ['left' => $left, 'right' => $right, 'indexes' => $indexes];
    }

    /**
     * 探测「操作列」在最终列定义中的索引（含 bulk / row_detail 等前置辅助列）。
     *
     * 识别依据（任一命中即可），覆盖项目里全部已知操作列写法：
     *  1. key 为 actions / action / operate / operation（中后台常见操作列键名）；
     *  2. label 为「操作」/ actions / operation（中文标题与英文标题）；
     *  3. 存在 actions 数组配置（行操作按钮声明）；
     *  4. render / xfRender 类型为 actions / dropdown / buttons（交互型渲染器）。
     *
     * 精确定位索引而非简单取「最后一列」，避免辅助列插入或操作列不在末位时冻结错位。
     *
     * @param  array<int,array<string,mixed>>  $columns  已含辅助列的最终列定义
     * @return array<int,int> 操作列索引列表（可能多列）
     */
    protected function detectActionColumnIndexes(array $columns): array
    {
        $actionKeys = ['actions', 'action', 'operate', 'operation'];
        $actionLabels = ['操作', 'actions', 'operation'];
        $actionRenders = ['actions', 'dropdown', 'buttons'];
        $indexes = [];

        foreach ($columns as $idx => $col) {
            if (! is_array($col)) {
                continue;
            }
            // 先判标量再转字符串：误传数组/对象列键时 (string) 会触发
            // "Array to string conversion" 警告（PHP 8.x 下污染日志 / 严格错误处理器抛异常）。
            $keyVal = $col['key'] ?? '';
            $labelVal = $col['label'] ?? '';
            $key = strtolower(trim(is_scalar($keyVal) ? (string) $keyVal : ''));
            $label = strtolower(trim(is_scalar($labelVal) ? (string) $labelVal : ''));
            $matched = in_array($key, $actionKeys, true)
                || in_array($label, $actionLabels, true)
                || (isset($col['actions']) && is_array($col['actions']));

            if (! $matched) {
                $render = $col['render'] ?? ($col['xfRender'] ?? null);
                $typeVal = is_array($render) ? ($render['type'] ?? '') : (is_string($render) ? $render : '');
                $type = is_scalar($typeVal) ? (string) $typeVal : '';
                $matched = in_array(strtolower($type), $actionRenders, true);
            }

            if ($matched) {
                $indexes[] = (int) $idx;
            }
        }

        return $indexes;
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $id = $this->resolveId('xf-datatable');
        // 列定义只规范化一次：辅助列插入前的「业务列快照」供后续计数 / 操作列探测复用，
        // 避免 html() 内重复调用 $this->columns()
        $columns = $this->columns();
        $baseColumns = $columns;
        // 统一搜索面板只渲染一次：配置下发（xfConfig.searchPanel）与 HTML 拼接共用同一结果，
        // 避免「判定是否渲染」与「实际渲染」两处逻辑漂移导致空面板 / 无绑定。
        $searchPanel = $this->renderSearchPanel($id, $columns, $baseColumns);
        // 快捷筛选标签（参照 FastAdmin 状态切换）：与搜索面板互不产生第二个表单，
        // 点击后由 bindSearchPanel 将选中值并入查询参数
        $quickFilters = $this->renderQuickFilters($id, (array) $this->get('quick_filters', []));

        // 交互增强：按需在最前插入辅助列
        // ① row_detail 行明细列
        if ($this->get('row_detail')) {
            array_unshift($columns, [
                'key' => '',
                'label' => '',
                'class' => 'xf-dt-detail-col',
                'sortable' => false,
                'searchable' => false,
            ]);
        }
        // ② show_detail dt-control 箭头独立列（不占用业务列——原列数据保持不变）
        foreach ($columns as $idx => $col) {
            if (! empty($col['show_detail'])) {
                $detailCfg = $col['show_detail'];
                array_splice($columns, $idx, 0, [[
                    'key' => '',
                    'label' => '',
                    'class' => 'dt-control',
                    'sortable' => false,
                    'searchable' => false,
                    '_xf_dt_control' => $detailCfg,
                ]]);
                break;
            }
        }
        // ③ bulk 批量选择列（最后 unshift，保持最左）
        if ($this->get('bulk')) {
            array_unshift($columns, [
                'key' => '',
                'label' => '',
                'class' => 'xf-dt-select-col',
                'sortable' => false,
                'searchable' => false,
            ]);
        }
        // ---------- 组装 DataTables 配置 ----------
        $dtColumns = [];
        foreach ($columns as $col) {
            $c = ['data' => $col['key'] !== '' ? $col['key'] : null];
            if (isset($col['sortable'])) {
                $c['orderable'] = (bool) $col['sortable'];
            }
            if (isset($col['searchable'])) {
                $c['searchable'] = (bool) $col['searchable'];
            }
            if (isset($col['visible'])) {
                $c['visible'] = (bool) $col['visible'];
            }
            if (isset($col['width'])) {
                $c['width'] = $col['width'];
            }
            if (isset($col['minWidth'])) {
                $c['minWidth'] = $col['minWidth'];
            }
            if (isset($col['class'])) {
                $c['className'] = $col['class'];
            }
            // dt-control 箭头独立辅助列（_xf_dt_control 为内部标记，传递 showDetail 配置）
            if (! empty($col['_xf_dt_control'])) {
                $val = $col['_xf_dt_control'];
                // 判断顺序至关重要：is_bool / is_string 必须先于任何 (string) 强转，
                // 否则传入 Closure 会触发 "Object of class Closure could not be converted to string" 致命错误
                if (is_bool($val)) {
                    $c['showDetail'] = true;
                } elseif (is_string($val)) {
                    // 'true' 字符串等价开启；其余字符串（如 JS 函数名）原样透传，保持回调能力
                    $c['showDetail'] = strtolower($val) === 'true' ? true : $val;
                } else {
                    // Closure 等不可序列化值无法透传给前端：降级为开启箭头列（与传 true 等效）
                    $c['showDetail'] = true;
                }
            }
            // 业务列的 show_detail：仅保留 showDetail 标记（dt-control 箭头已由独立辅助列承载）
            if (! empty($col['show_detail'])) {
                $c['showDetail'] = true;
            }
            // 模板渲染：{field} 占位符（由 xfadmin.js 解析）
            if (isset($col['template'])) {
                $c['xfTemplate'] = $col['template'];
            }
            // 徽章映射：值 => bootstrap 颜色
            if (isset($col['badges'])) {
                $c['xfBadges'] = $col['badges'];
            }
            // 富单元格渲染器
            $render = $this->columnRender($col);
            if ($render !== null) {
                $c['xfRender'] = $render;
                // 操作/交互列默认不排序不搜索
                if (in_array($render['type'], ['actions', 'buttons', 'dropdown', 'switch', 'toggle', 'input', 'select', 'sparkline', 'timeline'], true)) {
                    $c['orderable'] ??= isset($col['sortable']) ? (bool) $col['sortable'] : false;
                    $c['searchable'] ??= isset($col['searchable']) ? (bool) $col['searchable'] : false;
                }
                // data 为空的操作列使用整行数据
                if ($col['key'] === '' || ! isset($col['key'])) {
                    $c['data'] = null;
                }
            }
            // 任何 data 为空的列（操作列 / 明细列 / 选择列）都必须提供 defaultContent，
            // 否则 DataTables 会对每行抛出 "Requested unknown parameter" 警告
            if ($c['data'] === null) {
                $c['defaultContent'] ??= '';
            }
            $dtColumns[] = $c;
        }
        $config = [
            'columns' => $dtColumns,
            'searching' => (bool) $this->get('searching'),
            'ordering' => (bool) $this->get('ordering'),
            'paging' => (bool) $this->get('paging'),
            'info' => (bool) $this->get('info'),
            'processing' => (bool) $this->get('processing'),
            'pageLength' => $this->intOpt('page_length'),
            'lengthMenu' => $this->get('length_menu'),
            // 搜索延迟 1200ms + 首尾分页按钮（最佳实践）
            'searchDelay' => 1200,
            'pagingType' => 'first_last_numbers',
        ];

        // 默认排序：显式 order 优先；未显式声明时，按列级 default_sort 自动推导。
        // 输出仍是 DataTables 原生 [列索引, 方向] 格式（前端 ajax.data 会把它
        // 映射为「字段名 + asc/desc」再提交，因此索引只在浏览器端有意义）。
        $order = $this->get('order');
        if ($order === null || $order === []) {
            $derived = [];
            foreach ($columns as $index => $col) {
                $dir = $col['default_sort'] ?? null;
                if (! is_string($dir) || $dir === '') {
                    continue;
                }
                if (($col['sortable'] ?? true) === false || ($col['key'] ?? '') === '') {
                    continue;
                }
                $derived[] = [(int) $index, strtolower($dir) === 'desc' ? 'desc' : 'asc'];
            }
            $order = $derived;
        }
        if ($order !== null && $order !== []) {
            $config['order'] = $order;
        }
        if ($this->get('ajax')) {
            $config['ajax'] = $this->get('ajax');
            if ($this->get('server_side')) {
                $config['serverSide'] = true;
                // method=POST：数据请求改用 POST（前端自动附带 CSRF 头），
                // 彻底规避 GET 查询串长度限制 / WAF 拦截
                if (strtoupper($this->stringOpt('method', 'GET')) === 'POST') {
                    if (is_string($config['ajax'])) {
                        $config['ajax'] = ['url' => $config['ajax'], 'type' => 'POST'];
                    } elseif (is_array($config['ajax']) && ! isset($config['ajax']['type'])) {
                        // ajax 为数组时同样注入 type（不覆盖用户显式声明的 type）
                        $config['ajax']['type'] = 'POST';
                    }
                }
            }
        } else {
            $config['data'] = array_values((array) $this->get('data', []));
        }
        if ($this->get('fixed_header')) {
            $config['fixedHeader'] = true;
        }
        // 行明细展开与响应式展开都占用首列，二者互斥；启用明细时关闭响应式
        if ($this->get('responsive') && ! $this->get('row_detail')) {
            $config['responsive'] = true;
        }
        // 横向滚动：默认始终启用 scrollX + scrollY 联合模式。
        // 关键：DataTables 2.x 在 scrollX+scrollY 联合模式下创建协调的 .dt-scroll-head/.dt-scroll-body
        // 双表结构，列宽在固定高度容器内统一计算→表头表体完美对齐。
        // 仅 scrollX（无 scrollY）时双表独立计算列宽→严重错位。
        // - autoWidth: true + columns.adjust() 同步表头/表体列宽
        // - scrollCollapse: true 让表格高度随内容收缩，不产生多余空白
        // - scrollY: "100%" = 父容器高度，配合 scrollCollapse 多余空间缩至内容高度
        // 用户可通过 scroll_x=false / auto_width=false / scroll_y=false 显式关闭
        $disableScrollX = $this->get('scroll_x') === false || $this->get('auto_width') === false;
        if (! $disableScrollX) {
            $config['scrollX'] = true;
            $config['autoWidth'] = true;
            $config['scrollCollapse'] = true;
            // scrollX + scrollY 联合模式，保证表头表体列宽一致
            if ($this->get('scroll_y') !== false) {
                $config['scrollY'] = $this->get('scroll_y') ? $this->stringOpt('scroll_y') : '100%';
            }
        } elseif ($this->get('scroll_x') === true || count($baseColumns) > 10) {
            // 显式指定 scroll_x: true 或列数很多时强制启用
            $config['scrollX'] = true;
            $config['scrollCollapse'] = true;
            if ($this->get('scroll_y') !== false) {
                $config['scrollY'] = $this->get('scroll_y') ? $this->stringOpt('scroll_y') : '100%';
            }
        }
        // 延迟渲染：客户端大数据集仅渲染可视行，显著降低首屏 DOM 构建耗时。
        // 阈值 100 行：小表无收益且保持原有 select-all 行为；大表自动开启（可被 defer_render=false 关闭）
        $rowCount = is_array($this->get('data')) ? count((array) $this->get('data')) : 0;
        if ($this->get('defer_render') === true
            || (! $this->get('ajax') && $rowCount >= 100 && $this->get('defer_render') !== false)
        ) {
            $config['deferRender'] = true;
        }
        // 固定列（CSS sticky 实现，无需 FixedColumns 扩展；自动开启横向滚动）
        // 统一策略：无论业务侧是否显式声明 fixed_columns，只要表格存在操作列，
        // 都把它精确固定到最右侧，保证横向滚动/冻结列场景下操作按钮始终可见。
        //  - fixed_columns=false：显式关闭全部固定列（含自动固定）；
        //  - auto_fix_actions=false：仅关闭自动固定，保留显式 fixed_columns；
        //  - scroll_x=false：不自动固定（无横向滚动时固定无意义，也不强行开启）。
        // 显式声明的方向（left/right/indexes/fields）优先级高于自动探测，绝不覆盖。
        $fixedCols = $this->get('fixed_columns');
        $normalizedFixed = null;
        // 是否最终存在固定列（含 auto_fix_actions 自动探测出的操作列）。
        // 后续「是否强制 scrollX / 是否下发 fixedColumns / 是否套 table-responsive」
        // 三处必须共用同一判定，否则自动固定列与 table-responsive 会同时生效造成双滚动条。
        $hasFixedColumns = false;
        if ($fixedCols !== false) {
            if ($fixedCols === true) {
                $fixedCols = ['left' => 1];
            }
            if (! is_array($fixedCols) || $fixedCols === []) {
                $fixedCols = ['left' => 0, 'right' => 0, 'indexes' => []];
            }
            $normalizedFixed = $this->normalizeFixedColumns($fixedCols, $columns)
                ?? ['left' => 0, 'right' => 0, 'indexes' => []];

            if ($this->get('auto_fix_actions') !== false && $this->get('scroll_x') !== false) {
                $actionIndexes = $this->detectActionColumnIndexes($columns);
                if ($actionIndexes !== []) {
                    // 右侧冻结区必须是「连续到最后一列」的一组：CSS sticky right 从右边缘向内累计偏移，
                    // 若只冻结中间的操作列、其右侧普通列仍参与横向滚动，滚动时普通列会从冻结列下方穿过
                    // （冻结列 z-index 更高），造成列内容被遮挡。故从最左操作列起至末列整体纳入右侧冻结组，
                    // 操作列因其右侧列一并冻结而始终处于可视区内。
                    $groupStart = min($actionIndexes);
                    $totalColumns = count($columns);
                    for ($idx = $groupStart; $idx < $totalColumns; $idx++) {
                        // ??= 保证用户显式声明的 left/right 不被自动 right 覆盖
                        $normalizedFixed['indexes'][$idx] ??= 'right';
                    }
                    ksort($normalizedFixed['indexes']);
                }
            }

            $hasFixedColumns = $normalizedFixed['left'] || $normalizedFixed['right'] || $normalizedFixed['indexes'] !== [];
            if ($hasFixedColumns) {
                $config['scrollX'] = true;
            }
        }
        if ($this->get('auto_width') !== null) {
            $config['autoWidth'] = (bool) $this->get('auto_width');
        }
        if ($this->get('row_id')) {
            $config['rowId'] = $this->stringOpt('row_id');
        }
        if ($this->get('select')) {
            $config['select'] = $this->get('select') === true ? ['style' => 'multi'] : ['style' => $this->stringOpt('select')];
        }
        // 导出按钮：export 快捷开启（true=全格式；数组=指定格式）；亦支持 buttons 自定义
        $buttons = (array) $this->get('buttons', []);
        $export = $this->get('export');
        if ($export === true) {
            $buttons = array_merge($buttons, ['copy', 'excel', 'csv', 'pdf', 'print']);
        } elseif (is_array($export)) {
            $buttons = array_merge($buttons, $export);
        }
        // ------------------------------------------------------------------
        // DataTables 2.x 布局（layout 为唯一权威来源，不再依赖旧 dom 字符串）
        //
        // 关键缺陷修复：「每页 N 条」下拉（pageLength）默认落在 topStart（表格左上），
        // 而 info / paging 落在 bottomStart / bottomEnd，三者在视觉上被整张表隔开，
        // 用户读到「每页 10 条」后要跨一张表才能找到分页控件，形成「分页与每页割裂」。
        // 统一收敛：pageLength + info 放同一行左端，paging 放该行右端 →
        // 底部形成一个完整的「每页条数 | 记录区间 | 页码」分页条。
        // ------------------------------------------------------------------
        $layout = [
            // 顶部左侧：导出/刷新/全屏等工具按钮（无按钮时留空，不占位）
            'topStart' => $buttons !== [] ? ['buttons'] : [],
            // 顶部右侧：内置搜索框（仅 searching=true 或显式要求 topEnd 时输出，
            // 否则会与统一搜索面板同时出现两个搜索框 —— 重复搜索的直接来源）
            'topEnd' => $this->get('searching') || $this->get('search_panel_position') === 'topEnd'
                ? ['search']
                : [],
        ];
        // 底部左侧：每页条数 + 记录区间；底部右侧：页码。
        // 关闭 info 时不输出 info 特性；关闭 paging 时整个分页条不输出。
        if ($this->get('paging') || $this->get('info')) {
            $bottomStart = [];
            if ($this->get('paging')) {
                $bottomStart[] = 'pageLength';
            }
            if ($this->get('info')) {
                $bottomStart[] = 'info';
            }
            $layout['bottomStart'] = $bottomStart;
            $layout['bottomEnd'] = $this->get('paging') ? ['paging'] : [];
        }
        // 仅当任一位置有内容时才下发 layout：全空时交给 DataTables 默认行为，
        // 避免空数组触发「特性不存在」的初始化告警。
        if (array_filter($layout, static fn ($v) => $v !== [] && $v !== null) !== []) {
            $config['layout'] = $layout;
        }
        if ($buttons !== []) {
            $config['buttons'] = array_map([$this, 'mapButton'], $buttons);
        }
        if ($this->get('language')) {
            $config['language'] = $this->get('language');
        }
        // 状态持久化（DataTables 原生选项：排序/分页/列显隐持久化到 localStorage）
        // 注意：必须在 $config 拷入 $xfConfig 之前设置，否则丢失
        if ($this->get('state_save')) {
            $config['stateSave'] = true;
        }
        // 透传原生配置（最高优先级）
        $config = array_replace_recursive($config, (array) $this->get('options', []));

        $xfConfig = [
            'dt' => $config,
            'columnFilters' => (bool) $this->get('column_filters'),
            'processing' => (bool) $this->get('processing'),
            // 统一搜索面板：由 PHP 端 renderSearchPanel() 渲染，
            // 前端据此绑定唯一一套采集/提交逻辑（不再分别绑定 filterBar 与 customSearch，
            // 避免同一表单被两个监听器各提交一次 → 重复请求）。
            'searchPanel' => $searchPanel !== '',
            'quickFilters' => $quickFilters !== '',
            'searchAuto' => (bool) $this->get('filter_auto'),
            'searchExpand' => (bool) $this->get('search_expand'),
            'createdRow' => $this->get('created_row'),
            'drawCallback' => $this->get('draw_callback'),
        ];
        // 整行点击跳转：把 row_url（支持 {id} 占位符）透传给前端，由 initDataTable 绑定行点击。
        // 必须写在 $xfConfig 初始化之后——写在其前会被下面的数组字面量整体覆盖而丢失。
        if ($this->get('row_url')) {
            $xfConfig['rowUrl'] = $this->stringOpt('row_url');
        }
        if ((array) $this->get('filter_bar', []) !== [] || $this->get('filter_all')) {
            $xfConfig['filterBar'] = true;
            $xfConfig['filterAuto'] = (bool) $this->get('filter_auto');
        }
        if ($hasFixedColumns) {
            $xfConfig['fixedColumns'] = $normalizedFixed;
        }
        // 交互增强接线（供前端 initDataTable 消费）
        if ($this->get('bulk')) {
            $bulkCfg = is_array($this->get('bulk')) ? $this->get('bulk') : [];
            $xfConfig['bulk'] = [
                'checkbox' => $bulkCfg['checkbox'] ?? true,
                'actions' => array_values($bulkCfg['actions'] ?? []),
            ];
        }
        if ($this->get('row_detail')) {
            $detailCfg = $this->get('row_detail');
            $xfConfig['rowDetail'] = is_array($detailCfg) ? $detailCfg : ['columns' => null];
        }
        if ($this->get('row_group')) {
            // 兼容 'row_group' => 'office'（字段名）与 ['data'=>'office','empty'=>'…']（完整配置）两种写法
            $rg = $this->get('row_group');
            $groupCfg = is_array($rg) ? $rg : ['data' => (string) $rg];
            if (! empty($groupCfg['data'])) {
                $xfConfig['rowGroup'] = $groupCfg;
            }
        }
        // ---------- HTML ----------
        // dataset 直取配置：$xfConfig 中不存在 'dataset' 键，原 `?? ` 分支为死代码
        $dtDataset = $this->stringOpt('dataset', '');
        $html = '<table'.$this->attrs([
            'id' => $id,
            // 移除 w-100：避免 !important 宽度压制 min-width，确保 table-responsive 在内容/列过多时
            // 能出现水平滚动条；Bootstrap .table 自身已带 width:100%，列少时仍会自然撑满。
            'class' => $this->tableClass(),
            'data-xf' => 'datatable',
            'data-xf-dataset' => $dtDataset !== '' ? $dtDataset : null,
            'data-xf-config' => json_encode($xfConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP),
        ]).'>';

        // 表头 class：模板风格（thead-sm text-uppercase fs-xxs）+ 可选 table-light/table-dark
        $theadCls = Html::cls(
            $this->stringOpt('head_class', ''),
            $this->get('head_variant') ? 'table-'.$this->enum($this->get('head_variant'), ['light', 'dark', 'primary', 'secondary', 'success', 'danger', 'warning', 'info', 'striped', 'striped-dark'], 'light') : ''
        );
        $html .= '<thead'.($theadCls !== '' ? ' class="'.$this->escape($theadCls).'"' : '').'><tr>';
        foreach ($columns as $col) {
            // th 带上列 class（前端依赖 thead th.xf-dt-select-col 定位全选框等）
            $thCls = (string) ($col['class'] ?? '');
            // 列固定宽度 / 最小宽度：走 cssLen 白名单校验后落到 th 的内联 style，
            // 确保 DataTables 渲染后生效；非法值（如 "10px;position:fixed"）被丢弃而非拼接进 style
            $thStyle = '';
            if (isset($col['minWidth'])) {
                $minWidth = $this->cssLen($col['minWidth'], '');
                if ($minWidth !== '') {
                    $thStyle .= 'min-width:'.$minWidth.';';
                }
            }
            if (isset($col['width'])) {
                $width = $this->cssLen($col['width'], '');
                if ($width !== '') {
                    $thStyle .= 'width:'.$width.';';
                }
            }
            // 注意：不再支持列级自由 CSS 'style' 键——未文档化的任意声明串是
            // 「分号注入」向量（可追加 position:fixed 等声明），列级样式请用
            // 文档化的 width / minWidth / class 键表达
            $thAttr = ($thCls !== '' ? ' class="'.$this->escape($thCls).'"' : '')
                .($thStyle !== '' ? ' style="'.trim($thStyle).'"' : '');
            $html .= '<th'.$thAttr.'>'.$this->escape($col['label']).'</th>';
        }
        $html .= '</tr></thead>';
        // 始终输出空 tbody：保证 HTML 结构合法（DataTables 会在客户端/服务端填充行），
        // 避免初始化前出现无 tbody 的无效表格与布局抖动
        $html .= '<tbody></tbody>';
        $html .= '</table>';

        // 水平滚动容器：
        // - DataTables 2.x 启用 scrollX 时，会自动创建 .dt-scroll-body/.dt-scroll-head 结构
        // - 此时再套 .table-responsive 会导致双滚动条，故仅在未开启 scrollX 时包裹
        // - scrollX 默认启用（最佳实践），仅 scroll_x=false 时关闭
        $scrollXDisabled = $this->get('scroll_x') === false || $this->get('auto_width') === false;
        // 有固定列时 DataTables 已启用 scrollX 双表结构并自行提供横向滚动，
        // 再套 .table-responsive 会产生双滚动条；判定必须用归一化后的 $hasFixedColumns
        // （含 auto_fix_actions 自动固定的操作列），而非原始 fixed_columns 配置。
        if ($scrollXDisabled && ! $hasFixedColumns) {
            $html = '<div class="table-responsive">'.$html.'</div>';
        }
        // 搜索 / 过滤面板（统一单一来源，永不重复输出）
        // ------------------------------------------------------------------
        // 历史实现中 show_custom_search、filter_bar、filter_all 各自输出独立
        // <form>，再叠加 DataTables 内置 search，会出现 2~3 个搜索框与一次点击
        // 发多次请求的问题。此处收敛为 renderSearchPanel() 单一入口（已在
        // html() 开头渲染一次，与 xfConfig.searchPanel 共用同一结果）：
        //   · search 配置项为统一开关（true=按列自动 / 数组=自定义字段 / false=关闭）
        //   · search_fields、filter_bar、filter_all、show_custom_search 作为等价来源并入
        //     同一个 <form>，只输出一份搜索按钮与重置按钮
        //   · 空串表示该表格不需要搜索面板（不插入任何占位节点）
        if ($searchPanel !== '') {
            $html = $searchPanel.$html;
        }
        if ($quickFilters !== '') {
            $html = $quickFilters.$html;
        }
        // 「新增」弹窗按钮（点击后以弹窗加载服务端新建页面，提交成功自动刷新表格）
        $create = $this->get('create');
        if ($create) {
            $html = $this->renderCreateButton($id, is_array($create) ? $create : ['page' => is_scalar($create) ? (string) $create : '']).$html;
        }
        // 批量操作栏（选中行后显示，提交至各 action 的 url，{ids} 占位自动替换为选中 id 列表）
        if ($this->get('bulk')) {
            $bk = $this->get('bulk');
            $html = $this->renderBulkToolbar($id, is_array($bk) ? ($bk['actions'] ?? []) : []).$html;
        }

        return $html;
    }

    /**
     * 渲染统一的搜索 / 过滤面板（表格搜索能力的唯一入口）
     *
     * 设计目标：任何配置组合都只输出「一个」<form>，杜绝历史上
     * show_custom_search / filter_bar / filter_all / DataTables 内置 search
     * 并存导致的多个搜索框、一次点击多次请求。
     *
     * 字段来源（按优先级合并，同名字段后者去重）：
     *  1. `search` 配置项：true=按列自动生成；数组=自定义字段列表；false=完全关闭面板；
     *  2. `search_fields`：显式声明的搜索字段；
     *  3. `show_custom_search`：true 等价开启自动生成；数组等价自定义字段列表；
     *  4. `filter_bar`：过滤控件（支持 select/daterange/range/radio/checkbox 等 14 种类型）；
     *  5. `filter_all`：按列类型自动生成过滤控件。
     *
     * 面板结构：可折叠面板（`search_expand=true` 时默认展开），
     * 内部分为「搜索字段区」与「过滤控件区」，共用一组搜索 / 重置按钮，
     * 前端由 XFAdmin.bindSearchPanel 统一接管。
     *
     * @param  string  $tableId  表格 id
     * @param  array<int, array<string, mixed>>  $columns  含辅助列的完整列定义
     * @param  array<int, array<string, mixed>>  $baseColumns  仅业务列（用于自动生成，避免把选择/明细列变成搜索项）
     * @return string 面板 HTML；无需搜索时返回空串
     */
    protected function renderSearchPanel(string $tableId, array $columns, array $baseColumns): string
    {
        $search = $this->get('search');
        if ($search === false) {
            return '';
        }

        // ---- 收集显式声明的搜索字段 ----
        $fields = [];
        foreach ((array) $this->get('search_fields', []) as $field) {
            if (is_array($field)) {
                $fields[] = $field;
            }
        }
        // 修复：show_custom_search 传数组时应视为「自定义字段列表」，
        // 此前被布尔强转成 true 而退化为按列自动生成，导致自定义字段被静默忽略。
        $showCustom = $this->get('show_custom_search');
        if (is_array($showCustom)) {
            foreach ($showCustom as $field) {
                if (is_array($field)) {
                    $fields[] = $field;
                }
            }
            $showCustom = true;
        }
        // search 传数组时同样是自定义字段列表
        if (is_array($search)) {
            foreach ($search as $field) {
                if (is_array($field)) {
                    $fields[] = $field;
                }
            }
            $search = true;
        }

        // ---- 自动生成：仅当未显式声明字段时按列推导 ----
        if ($fields === [] && ($search === true || $showCustom === true)) {
            $fields = $this->autoSearchFields($baseColumns);
        }

        // ---- 过滤控件（与搜索字段合并进同一表单）----
        $filterControls = (array) $this->get('filter_bar', []);
        if ($this->get('filter_all')) {
            $filterControls = array_merge($filterControls, $this->buildAutoFilterBar($baseColumns, $filterControls));
        }

        if ($fields === [] && $filterControls === []) {
            return '';
        }

        // ---- 字段去重：搜索字段与过滤控件同名字段只保留先出现者 ----
        $fields = $this->dedupeSearchFields($fields, $filterControls);

        // 所有搜索字段统一走 14 种过滤控件渲染器（select / select2 / date /
        // daterange / datetime / number / range / radio / checkboxes / autocomplete ...），
        // 杜绝两套控件实现导致的样式、高度、采集协议不一致。
        $searchControls = $this->renderFilterControls($tableId, $this->normalizeSearchFields($fields));
        $filterHtml = $this->renderFilterControls($tableId, $filterControls);
        $controls = $searchControls.$filterHtml;
        if ($controls === '') {
            return '';
        }

        $expand = (bool) $this->get('search_expand');
        // 兼容标记说明：面板同时保留 custom-datatable-search / data-xf-filter-for 等
        // 历史标记，使既有页面样式、外部脚本与旧契约检测继续成立；
        // 但它们由同一套绑定逻辑接管（bindSearchPanel），不会产生第二个表单或第二次请求。
        $panelClass = Html::cls('xf-dt-search-panel', 'custom-datatable-search', $expand ? 'is-expanded' : '');
        $ariaHidden = $expand ? 'false' : 'true';

        return '<div class="xf-dt-search-tools">'
            .'<span class="xf-dt-search-tools-label"><i class="ti ti-adjustments-horizontal me-1"></i>筛选与排序</span>'
            .'<button type="button" class="btn btn-sm btn-soft-secondary date-table-tools-search-btn xf-dt-search-toggle"'
            .' data-xf-search-toggle="#'.$this->escape($tableId).'"'
            .' aria-controls="xf-search-panel-'.$this->escape($tableId).'"'
            .' aria-expanded="'.($expand ? 'true' : 'false').'" aria-label="'.($expand ? '收起搜索' : '展开搜索').'">'
            .'<i class="ti ti-'.($expand ? 'x' : 'search').'"></i> '.($expand ? '收起' : '搜索').'</button></div>'
            .'<div id="xf-search-panel-'.$this->escape($tableId).'" class="'.$panelClass.'"'
            .' data-xf-search-for="#'.$this->escape($tableId).'"'
            .' data-xf-filter-for="'.$this->escape($tableId).'"'
            .' aria-hidden="'.$ariaHidden.'">'
            .'<form class="row g-2 align-items-end xf-filter-bar" data-xf-search-form autocomplete="off">'
            .$controls
            .'<div class="col-12 d-flex flex-wrap gap-2 align-items-center xf-dt-search-actions">'
            .'<span class="text-muted small me-auto xf-dt-search-hint"></span>'
            .'<div class="d-flex align-items-center gap-2 xf-dt-search-buttons">'
            // type=submit 让「点击搜索」与「回车」统一走 submit 监听，
            // 不再同时绑定 click 与 keyup Enter（那会导致一次回车发两次请求）。
            .'<button type="submit" class="btn btn-primary btn-search-submit" data-xf-search-submit><i class="ti ti-search me-1"></i> 搜索</button>'
            .'<button type="button" class="btn btn-soft-secondary xf-filter-reset" data-xf-search-reset><i class="ti ti-rotate me-1"></i> 重置</button>'
            .'</div></div>'
            .'</form></div>';
    }

    /**
     * 按列自动推导搜索字段（仅有真实字段且未禁用搜索的列参与）
     *
     * 控件类型推断顺序：
     *  1. 列显式声明 `search_type` —— 最高优先级；
     *  2. 列声明 `options`（枚举）→ select；
     *  3. 字段名匹配日期/时间特征 → daterange；
     *  4. 其余 → text。
     *
     * @param  array<int, array<string, mixed>>  $columns  业务列定义
     * @return array<int, array<string, mixed>> 搜索字段配置
     */
    protected function autoSearchFields(array $columns): array
    {
        $fields = [];
        foreach ($columns as $col) {
            if (! is_array($col) || ($col['searchable'] ?? true) === false) {
                continue;
            }
            $keyVal = $col['key'] ?? '';
            $labelVal = $col['label'] ?? '';
            // 键/标题误传数组或对象时跳过，避免 PHP 8.x 数组转字符串告警
            if (! is_scalar($keyVal) || ! is_scalar($labelVal)) {
                continue;
            }
            $key = (string) $keyVal;
            if ($key === '' || ! empty($col['actions']) || ! empty($col['_xf_dt_control'])) {
                continue;
            }

            $field = [
                'data' => $key,
                'label' => (string) $labelVal,
            ];

            // 1. 显式控件类型
            $searchType = $col['search_type'] ?? null;
            if (is_string($searchType) && $searchType !== '') {
                $field['type'] = $searchType;
            } elseif (! empty($col['options']) && is_array($col['options'])) {
                // 2. 枚举列 → 下拉
                $field['type'] = 'select';
                $field['options'] = $col['options'];
            } elseif ($this->looksLikeDateField($key)) {
                // 3. 日期字段 → 区间
                $field['type'] = 'daterange';
            }

            // 搜索运算符透传给前端（由前端作为 op[字段] 参数下发，服务端据此选择比较方式）
            if (isset($col['search_operate']) && is_string($col['search_operate']) && $col['search_operate'] !== '') {
                $field['operate'] = $col['search_operate'];
            }

            $fields[] = $field;
        }

        return $fields;
    }

    /** 字段名是否呈现日期/时间特征（用于自动推导日期区间控件） */
    protected function looksLikeDateField(string $key): bool
    {
        return (bool) preg_match('/(?:^|_)(?:created_at|updated_at|deleted_at|date|time|start|end|_at)(?:_|$)/i', $key)
            || (bool) preg_match('/(?:created_at|updated_at|deleted_at|date_time|datetime|start_time|end_time)$/i', $key);
    }

    /**
     * 搜索字段去重：与过滤控件同名（或同前缀）的搜索字段不再生成，避免同一参数出现两个控件
     *
     * @param  array<int, array<string, mixed>>  $fields  搜索字段
     * @param  array<int, array<string, mixed>>  $filterControls  过滤控件
     * @return array<int, array<string, mixed>> 去重后的搜索字段
     */
    protected function dedupeSearchFields(array $fields, array $filterControls): array
    {
        $occupied = [];
        foreach ($filterControls as $control) {
            if (is_array($control) && isset($control['name']) && is_scalar($control['name'])) {
                $occupied[(string) $control['name']] = true;
            }
        }
        if ($occupied === []) {
            return $fields;
        }

        $kept = [];
        foreach ($fields as $field) {
            $name = $field['data'] ?? $field['name'] ?? null;
            if (is_scalar($name) && isset($occupied[(string) $name])) {
                continue;
            }
            $kept[] = $field;
        }

        return $kept;
    }

    /**
     * 渲染搜索字段控件（统一 `data-xf-search` 标记，供前端采集）
     *
     * 每个字段支持：data/label/type（text|select|number|date|daterange|datetime）/
     * options/placeholder/width/operate/html（完全自定义）。
     *
     * @param  array<int, array<string, mixed>>  $fields  搜索字段
     * @return string 控件 HTML
     */
    /**
     * 把 search_fields 归一为统一过滤控件配置
     *
     * 支持 data/name、label、type（14 种）、options、placeholder、width、
     * operate/op、min/max/step 等键，并与 filter_bar 共用渲染与采集协议。
     *
     * @param  array<int, mixed>  $fields  搜索字段配置
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeSearchFields(array $fields): array
    {
        $normalized = [];
        foreach ($fields as $field) {
            if (! is_array($field)) {
                continue;
            }
            $name = $field['name'] ?? $field['data'] ?? null;
            if (! is_scalar($name) || (string) $name === '') {
                if (isset($field['html'])) {
                    $normalized[] = $field;
                }

                continue;
            }
            $item = $field;
            $item['name'] = (string) $name;
            $item['label'] = is_scalar($field['label'] ?? null) ? (string) $field['label'] : $item['name'];
            $item['type'] = is_scalar($field['type'] ?? null) ? (string) $field['type'] : 'text';
            // 统一响应式宽度：xs 单列、sm/md 两列、lg 三列、xl 四列，单行可并排展示多个条件
            $item['width'] ??= 'col-12 col-sm-6 col-lg-4 col-xl-3';
            if (isset($field['operate'])) {
                $item['op'] = $field['operate'];
            }
            $normalized[] = $item;
        }

        return $normalized;
    }

    /**
     * 搜索字段控件渲染（统一委托给 renderFilterControls，保持方法契约）
     *
     * @param  array<int, array<string, mixed>>  $fields  搜索字段
     * @param  string  $tableId  表格 id
     */
    protected function renderSearchFieldControls(array $fields, string $tableId = ''): string
    {
        return $this->renderFilterControls($tableId, $this->normalizeSearchFields($fields));
    }

    /**
     * 渲染快捷筛选标签组（参照 FastAdmin 的状态切换）
     *
     * 与搜索面板不是同一个 <form>，因此不会引入第二个搜索表单：
     * 点击标签只更新一个内部状态，由 bindSearchPanel 在下次采集时
     * 把该状态并入查询参数（若搜索面板里存在同名字段，同步写入其控件值，
     * 保证「面板显示」与「实际查询」始终一致）。
     *
     * 配置：
     *   'quick_filters' => [
     *       ['label' => '全部', 'value' => ''],                          // 默认第一项为选中态
     *       ['label' => '启用', 'name' => 'status', 'value' => '1', 'variant' => 'success'],
     *       ['label' => '停用', 'name' => 'status', 'value' => '0', 'variant' => 'danger'],
     *   ]
     *
     * @param  string  $tableId  表格 id
     * @param  array<int, mixed>  $filters  标签配置
     * @return string 标签组 HTML；无有效项时返回空串
     */
    protected function renderQuickFilters(string $tableId, array $filters): string
    {
        $defaultName = $this->stringOpt('search_quick_name', 'status');
        $allowedVariants = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];
        $buttons = '';
        $position = 0;

        foreach ($filters as $item) {
            if (! is_array($item)) {
                continue;
            }
            $label = is_scalar($item['label'] ?? null) ? (string) $item['label'] : '';
            if ($label === '') {
                continue;
            }
            $nameRaw = $item['name'] ?? $item['field'] ?? null;
            $name = is_scalar($nameRaw) && $nameRaw !== '' ? (string) $nameRaw : $defaultName;
            $value = is_scalar($item['value'] ?? null) ? (string) $item['value'] : '';
            $variant = is_scalar($item['variant'] ?? null) ? strtolower((string) $item['variant']) : '';
            $variant = in_array($variant, $allowedVariants, true) ? $variant : 'secondary';
            // 首项且值为空时默认选中（等价「全部」）
            $active = isset($item['active']) ? (bool) $item['active'] : ($position === 0 && $value === '');

            $buttons .= '<button type="button"'
                .' class="btn btn-sm '.($active ? 'btn-'.$variant : 'btn-soft-'.$variant).' xf-dt-quick'.($active ? ' active' : '').'"'
                .' data-xf-quick-name="'.$this->escape($name).'"'
                .' data-xf-quick-value="'.$this->escape($value).'"'
                .' aria-pressed="'.($active ? 'true' : 'false').'">'
                .$this->escape($label).'</button>';
            $position++;
        }

        if ($buttons === '') {
            return '';
        }

        return '<div class="xf-dt-quick-filters d-flex flex-wrap gap-2 mb-2" data-xf-quick-for="#'.$this->escape($tableId).'"'
            .' role="group" aria-label="快捷筛选">'.$buttons.'</div>';
    }

    /**
     * 渲染「新增」按钮组：弹窗快速新增（page 键）+ 整页创建表单链接（url 键），可并存、向后兼容。
     *
     * 'create' => '/admin/users/create'                      // 仅弹窗（等价 page）
     * 'create' => ['page' => '/admin/users/create', 'label' => '新增用户', 'title' => '新增用户',
     *              'size' => 'lg', 'frame' => false, 'icon' => 'ti ti-plus', 'class' => 'btn-primary']
     * 'create' => ['url' => '/admin/users/create', 'label' => '新建']    // 仅整页表单
     * 'create' => ['page' => '.../create', 'url' => '.../create',
     *              'label' => '新建', 'urlLabel' => '完整创建', 'urlIcon' => 'ti ti-file-plus']
     *
     * 弹窗按钮依赖前端 [data-xf-page-dialog] 声明式接线；url 链接为普通 <a href>，实现页面级创建跳转闭环。
     */
    protected function renderCreateButton(string $tableId, array $cfg): string
    {
        $dialogPage = (string) ($cfg['page'] ?? '');
        $pageUrl = (string) ($cfg['url'] ?? '');
        if ($dialogPage === '' && $pageUrl === '') {
            return '';
        }
        $label = (string) ($cfg['label'] ?? '新增');
        $icon = (string) ($cfg['icon'] ?? 'ti ti-plus');
        $cls = Html::cls('btn btn-sm', (string) ($cfg['class'] ?? 'btn-primary'));

        $btns = '';
        // 弹窗快速新增
        if ($dialogPage !== '') {
            $btns .= '<button type="button" class="'.$this->escape($cls).'"'
                .' data-xf-page-dialog="'.$this->escape($dialogPage).'"'
                .' data-xf-title="'.$this->escape((string) ($cfg['title'] ?? $label)).'"'
                .' data-xf-size="'.$this->escape((string) ($cfg['size'] ?? 'lg')).'"'
                .(! empty($cfg['frame']) ? ' data-xf-frame' : '')
                .' data-xf-table="#'.$this->escape($tableId).'">'
                .($icon !== '' ? '<i class="'.$this->escape($icon).' me-1"></i>' : '')
                .$this->escape($label).'</button>';
        }
        // 整页创建表单链接
        if ($pageUrl !== '') {
            $urlLabel = (string) ($cfg['urlLabel'] ?? $label);
            $urlIcon = (string) ($cfg['urlIcon'] ?? 'ti ti-file-plus');
            $urlCls = Html::cls('btn btn-sm', (string) ($cfg['urlClass'] ?? 'btn-outline-primary'));
            $btns .= '<a href="'.$this->escape($this->safeUrl($pageUrl, '#')).'" class="'.$this->escape($urlCls).'"'
                .(($cfg['target'] ?? '') !== '' ? ' target="'.$this->escape((string) $cfg['target']).'"' : '')
                .'>'
                .($urlIcon !== '' ? '<i class="'.$this->escape($urlIcon).' me-1"></i>' : '')
                .$this->escape($urlLabel).'</a>';
        }

        return '<div class="xf-dt-create mb-2 d-flex gap-2 flex-wrap">'.$btns.'</div>';
    }

    /**
     * 渲染「批量操作」工具栏（依赖前端 XFAdmin.bindBulk 接管选择框与提交）。
     *
     * 工具栏默认隐藏，前端在勾选行后自动显示并展示已选数量；每个动作按钮：
     *   - data-xf-bulk-action  标记该按钮为批量动作
     *   - data-url             目标地址，支持 {ids} 占位符（自动替换为逗号分隔的选中行 id）
     *   - data-method          HTTP 方法（默认 POST）
     *   - data-confirm         提交前的确认文案（为空则不确认）
     *   - data-reload          "0" 表示成功后仅本地重绘、不向服务端重载（默认重载）
     *
     * 'bulk' => ['actions' => [
     *     ['label' => '启用', 'icon' => 'ti ti-check', 'class' => 'btn-soft-success',
     *      'url' => '/admin/users/batch-enable', 'method' => 'POST', 'confirm' => '确认启用选中用户？'],
     * ]]
     */
    protected function renderBulkToolbar(string $tableId, array $actions): string
    {
        // 无动作时仍输出容器（便于后续前端动态注入），但隐藏
        if ($actions === []) {
            return '<div class="xf-dt-bulk d-none card card-body py-2 px-3 mb-2 d-flex align-items-center gap-2"'
                .' data-dt="'.$this->escape($tableId).'">'
                .'<span class="xf-dt-bulk-count text-muted small">已选 <b class="text-primary">0</b> 项</span></div>';
        }
        $btns = '';
        foreach ($this->normalizeActions($actions) as $a) {
            $label = (string) ($a['label'] ?? '操作');
            $icon = (string) ($a['icon'] ?? '');
            $cls = Html::cls('btn btn-sm', (string) ($a['class'] ?? 'btn-outline-secondary'));
            $url = (string) ($a['url'] ?? '');
            $method = strtoupper((string) ($a['method'] ?? 'POST'));
            $confirm = (string) ($a['confirm'] ?? '');
            $reload = ! isset($a['reload']) || $a['reload'];
            // 批量动作名（后端据此分发领域动作 / 状态流转 / 启用停用 / 删除等）
            $actName = (string) ($a['action'] ?? '');

            $btns .= '<button type="button" class="'.$this->escape($cls).'"'
                .' data-xf-bulk-action data-url="'.$this->escape($url).'"'
                .' data-method="'.$this->escape($method).'"'
                .(! empty($confirm) ? ' data-confirm="'.$this->escape($confirm).'"' : '')
                .(! empty($actName) ? ' data-action="'.$this->escape($actName).'"' : '')
                .' data-reload="'.($reload ? '1' : '0').'">'
                .($icon !== '' ? '<i class="'.$this->escape($icon).' me-1"></i>' : '')
                .$this->escape($label).'</button>';
        }

        return '<div class="xf-dt-bulk d-none card card-body py-2 px-3 mb-2 d-flex flex-wrap align-items-center gap-2"'
            .' data-dt="'.$this->escape($tableId).'">'
            .'<span class="xf-dt-bulk-count text-muted small me-1">已选 <b class="text-primary">0</b> 项</span>'
            .'<div class="btn-group btn-group-sm">'.$btns.'</div></div>';
    }

    /**
     * 渲染过滤工具栏
     *
     * 'filter_bar' => [
     *     ['name' => 'status', 'label' => '状态', 'options' => ['on' => '启用', 'off' => '停用']],   // select
     *     ['name' => 'vips', 'label' => 'VIP', 'options' => [...], 'multiple' => true],              // 多选（select2 交互，值逗号连接，配 op=in）
     *     ['name' => 'cate', 'type' => 'select2', 'options' => [...]],         // 单选亦可用 select2（可搜索）
     *     ['name' => 'keyword', 'label' => '关键词', 'type' => 'text', 'placeholder' => '姓名/邮箱'],
     *     ['name' => 'score', 'label' => '积分', 'type' => 'range'],           // 数值区间 => score_min / score_max
     *     ['name' => 'reg', 'label' => '注册时间', 'type' => 'daterange'],     // 日期区间 => reg_from / reg_to
     *     ['name' => 'created', 'type' => 'datetimerange'],                    // 日期时间区间 => created_from / created_to
     *     ['name' => 'date_from', 'label' => '开始日期', 'type' => 'date'],
     *     ['name' => 'at', 'type' => 'datetime'],                              // 日期时间
     *     ['name' => 'time', 'type' => 'time'],                                // 时间
     *     ['name' => 'duty', 'type' => 'timerange'],                           // 时间区间 => duty_from / duty_to
     *     ['name' => 'month', 'type' => 'month'],  ['name' => 'week', 'type' => 'week'],  ['name' => 'year', 'type' => 'year'],
     *     ['name' => 'balance', 'type' => 'number', 'min' => 0, 'step' => 100],
     *     ['name' => 'vip', 'type' => 'checkbox', 'label' => '仅VIP', 'value' => '1'],   // 勾选生效
     *     ['name' => 'level', 'type' => 'radio', 'options' => [...]],          // 按钮组单选
     *     ['name' => 'tags', 'type' => 'checkboxes', 'options' => [...]],      // 复选组（值逗号连接）
     *     ['name' => 'color', 'type' => 'color'],                              // 颜色选择
     * ]
     * 默认点击「搜索」按钮才发起过滤请求（filter_auto=true 可改为即改即查）。
     * 区间控件与 Support\DataSet 的 op 过滤规则（>= <= date_from date_to in between）搭配即可零代码完成服务端过滤。
     */
    protected function renderFilterBar(string $tableId, array $controls): string
    {
        return '<form class="row g-2 mb-3 xf-filter-bar" data-xf-filter-for="'.$this->escape($tableId).'" onsubmit="return false;">'
            .$this->renderFilterControls($tableId, $controls)
            .'<div class="col-12 col-md-auto d-flex align-items-end gap-2 ms-md-auto">'
            .'<button type="submit" class="btn btn-sm btn-primary px-3 xf-filter-search"><i class="ti ti-search"></i> 搜索</button>'
            .'<button type="button" class="btn btn-sm btn-soft-secondary xf-filter-reset"><i class="ti ti-rotate"></i> 重置</button></div>'
            .'</form>';
    }

    /**
     * 生成过滤控件片段（不含 <form> 包裹，供统一搜索面板与旧过滤栏共用）
     *
     * 控件统一带 `xf-filter` 类与 `data-filter="参数名"` 标记，前端按此采集值。
     *
     * @param  string  $tableId  表格 id（用于生成唯一控件 id）
     * @param  array<int, array<string, mixed>>  $controls  控件配置
     * @return string 控件 HTML 片段
     */
    protected function renderFilterControls(string $tableId, array $controls): string
    {
        $html = '';
        foreach ($controls as $c) {
            // 开发者完全自定义控件：['html' => '<div>...任意表单控件...</div>', 'width' => 'col-3']
            // 控件内部凡带 class="xf-filter" data-filter="参数名" 的元素都会被自动采集进查询参数
            if (is_array($c) && isset($c['html'])) {
                $html .= '<div class="'.$this->escape($c['width'] ?? 'col-12 col-sm-6 col-lg-4 col-xl-3').'">'.(string) $c['html'].'</div>';

                continue;
            }
            if (! is_array($c) || empty($c['name'])) {
                continue;
            }
            $name = (string) $c['name'];
            $type = (string) ($c['type'] ?? 'select');
            $width = (string) ($c['width'] ?? 'col-12 col-sm-6 col-lg-4 col-xl-3');
            $placeholder = (string) ($c['placeholder'] ?? '');
            $opRaw = $c['op'] ?? $c['operate'] ?? '';
            $opAttr = ' data-xf-search="'.$this->escape($name).'"';
            if (is_scalar($opRaw) && (string) $opRaw !== '') {
                $opAttr .= ' data-xf-filter-op="'.$this->escape((string) $opRaw).'" data-xf-search-op="'.$this->escape((string) $opRaw).'"';
            }
            $numAttrs = '';
            foreach (['min', 'max', 'step'] as $na) {
                if (isset($c[$na]) && is_numeric($c[$na])) {
                    $numAttrs .= ' '.$na.'="'.$this->escape($c[$na]).'"';
                }
            }
            $html .= '<div class="'.$this->escape($width).'">';
            if (! empty($c['label'])) {
                $html .= '<label class="form-label mb-1">'.$this->escape($c['label']).'</label>';
            }
            // 原生日期/时间族控件（浏览器随系统语言自动本地化，中文环境即中文界面）
            $nativeDate = ['date' => 'date', 'datetime' => 'datetime-local', 'time' => 'time', 'month' => 'month', 'week' => 'week'];
            if (isset($nativeDate[$type])) {
                $html .= '<input type="'.$nativeDate[$type].'" lang="zh-CN" class="form-control xf-filter" data-filter="'.$this->escape($name).'"'.$opAttr.' title="'.$this->escape($c['label'] ?? $name).'">';
            } elseif ($type === 'daterange' || $type === 'datetimerange' || $type === 'timerange') {
                $it = ['daterange' => 'date', 'datetimerange' => 'datetime-local', 'timerange' => 'time'][$type];
                $html .= '<div class="input-group flex-nowrap">'
                    .'<input type="'.$it.'" lang="zh-CN" class="form-control xf-filter" data-filter="'.$this->escape($name).'_from" title="起始">'
                    .'<span class="input-group-text px-1">~</span>'
                    .'<input type="'.$it.'" lang="zh-CN" class="form-control xf-filter" data-filter="'.$this->escape($name).'_to" title="结束">'
                    .'</div>';
            } elseif ($type === 'year') {
                $y = (int) date('Y');
                $from = (int) ($c['from'] ?? $y - 10);
                $html .= '<select class="form-select xf-filter" data-filter="'.$this->escape($name).'"'.$opAttr.'><option value="">'.$this->escape($placeholder !== '' ? $placeholder : '全部年份').'</option>';
                for ($i = $y; $i >= $from; $i--) {
                    $html .= '<option value="'.$i.'">'.$i.' 年</option>';
                }
                $html .= '</select>';
            } elseif ($type === 'color') {
                $html .= '<input type="color" class="form-control form-control-color w-100 xf-filter" data-filter="'.$this->escape($name).'" value="'.$this->escape($c['value'] ?? '#3e60d5').'">';
            } elseif ($type === 'checkboxes') {
                $html .= '<div class="xf-filter-checks d-flex flex-wrap gap-2 pt-1" data-filter="'.$this->escape($name).'">';
                foreach ((array) ($c['options'] ?? []) as $v => $t) {
                    $cid = 'xf-fbc-'.$this->escape($tableId.'-'.$name.'-'.$v);
                    $html .= '<div class="form-check form-check-inline m-0">'
                        .'<input type="checkbox" class="form-check-input" value="'.$this->escape($v).'" id="'.$cid.'">'
                        .'<label class="form-check-label small" for="'.$cid.'">'.$this->escape($t).'</label></div>';
                }
                $html .= '</div>';
            } elseif ($type === 'number') {
                $html .= '<input type="number" class="form-control xf-filter" data-filter="'.$this->escape($name).'" placeholder="'.$this->escape($placeholder).'"'.$opAttr.$numAttrs.'>';
            } elseif ($type === 'range') {
                $html .= '<div class="input-group flex-nowrap">'
                    .'<input type="number" class="form-control xf-filter" data-filter="'.$this->escape($name).'_min" placeholder="'.$this->escape($c['min_placeholder'] ?? '最小').'"'.$numAttrs.'>'
                    .'<span class="input-group-text px-1">~</span>'
                    .'<input type="number" class="form-control xf-filter" data-filter="'.$this->escape($name).'_max" placeholder="'.$this->escape($c['max_placeholder'] ?? '最大').'"'.$numAttrs.'>'
                    .'</div>';
            } elseif ($type === 'text' || $type === 'search') {
                $html .= '<input type="'.($type === 'search' ? 'search' : 'text').'" class="form-control xf-filter" data-filter="'.$this->escape($name).'" placeholder="'.$this->escape($placeholder).'"'.$opAttr.'>';
            } elseif ($type === 'checkbox' || $type === 'switch') {
                $html .= '<div class="form-check'.($type === 'switch' ? ' form-switch' : '').' mt-1">'
                    .'<input type="checkbox" class="form-check-input xf-filter" data-filter="'.$this->escape($name).'" value="'.$this->escape($c['value'] ?? '1').'" id="xf-fb-'.$this->escape($tableId.'-'.$name).'">'
                    .'<label class="form-check-label small" for="xf-fb-'.$this->escape($tableId.'-'.$name).'">'.$this->escape($c['text'] ?? $placeholder ?: '启用').'</label>'
                    .'</div>';
            } elseif ($type === 'radio') {
                $html .= '<div class="btn-group w-100 xf-filter-radio" data-filter="'.$this->escape($name).'" role="group">';
                $html .= '<button type="button" class="btn btn-outline-secondary active" data-value="">全部</button>';
                foreach ((array) ($c['options'] ?? []) as $v => $t) {
                    $html .= '<button type="button" class="btn btn-outline-secondary" data-value="'.$this->escape($v).'">'.$this->escape($t).'</button>';
                }
                $html .= '</div>';
            } elseif ($type === 'slider' || $type === 'range-slider') {
                // 双滑块范围过滤：data-type=slider，值形如 lo-hi（* 表示不限）
                $smin = $c['min'] ?? 0;
                $smax = $c['max'] ?? 100;
                $sstep = $c['step'] ?? 1;
                $suffix = $c['suffix'] ?? '';
                $html .= '<div class="xf-filter xf-slider-filter" data-type="slider" data-filter="'.$this->escape($name).'">'
                    .'<div class="d-flex justify-content-between small text-muted mb-1"><span class="xf-slider-lo-label"></span><span class="xf-slider-hi-label"></span></div>'
                    .'<input type="range" class="xf-slider-lo form-range" min="'.$this->escape($smin).'" max="'.$this->escape($smax).'" step="'.$this->escape($sstep).'" value="'.$this->escape($smin).'" data-suffix="'.$this->escape($suffix).'">'
                    .'<input type="range" class="xf-slider-hi form-range" min="'.$this->escape($smin).'" max="'.$this->escape($smax).'" step="'.$this->escape($sstep).'" value="'.$this->escape($smax).'" data-suffix="'.$this->escape($suffix).'">'
                    .'<input type="hidden" data-xf-min value="'.$this->escape($smin).'">'
                    .'<input type="hidden" data-xf-max value="'.$this->escape($smax).'">'
                    .'</div>';
            } elseif ($type === 'tree') {
                // 树形选择过滤：options 为 [['value'=>..,'label'=>..,'children'=>[...]]] 层级结构
                $html .= '<div class="xf-filter xf-tree-filter" data-type="tree" data-filter="'.$this->escape($name).'">';
                $html .= $this->renderTreeFilter($c['options'] ?? [], $tableId, $name);
                $html .= '</div>';
            } elseif ($type === 'autocomplete') {
                // 自动完成过滤：datalist 提供候选（或 data-url 走远程搜索）
                $remote = $c['url'] ?? '';
                $html .= '<input type="text" class="form-control xf-filter" data-type="autocomplete" data-filter="'.$this->escape($name).'"'.$opAttr
                    .' placeholder="'.$this->escape($placeholder ?: '输入并选择').'"'.($remote ? ' data-url="'.$this->escape($remote).'"' : '').' list="xf-ac-'.$this->escape($tableId.'-'.$name).'">';
                if (! $remote && ! empty($c['options'])) {
                    $html .= '<datalist id="xf-ac-'.$this->escape($tableId.'-'.$name).'">';
                    foreach ((array) $c['options'] as $v => $t) {
                        $html .= '<option value="'.$this->escape($v).'">'.$this->escape($t).'</option>';
                    }
                    $html .= '</datalist>';
                }
            } elseif ($type === 'custom') {
                // 完全自定义过滤控件：开发者传入 'control' => '<任意带 class="xf-filter" data-filter="x" 的 HTML>'
                // 前端通过 data-xf-custom-value 或 xf:filter-custom 事件获取值
                $html .= '<div class="xf-filter xf-filter-custom" data-filter="'.$this->escape($name).'">'.(string) ($c['control'] ?? '').'</div>';
            } else {
                // select / select2（multiple 时自动启用 select2 多选交互）
                $multiple = ! empty($c['multiple']);
                $useS2 = $multiple || $type === 'select2';
                $html .= '<select class="form-select xf-filter'.($useS2 ? ' xf-filter-s2' : '').'" data-filter="'.$this->escape($name).'"'.$opAttr
                    .($multiple ? ' multiple' : '')
                    .($useS2 ? ' data-placeholder="'.$this->escape($placeholder !== '' ? $placeholder : '全部').'"' : '').'>'
                    .($multiple ? '' : '<option value="">'.$this->escape($placeholder !== '' ? $placeholder : '全部').'</option>');
                foreach ((array) ($c['options'] ?? []) as $v => $t) {
                    $html .= '<option value="'.$this->escape($v).'">'.$this->escape($t).'</option>';
                }
                $html .= '</select>';
            }
            $html .= '</div>';
        }

        return $html;
    }

    /**
     * 依据列定义自动生成「全部列」筛选控件
     *
     * filter_all=true 时调用。按字段类型推断控件形态：
     *  - 显式声明 filter=false 的列：跳过（业务侧不希望暴露筛选）；
     *  - 显式声明 filter 元信息（数组）的列：优先采用（如枚举列指定 select + options）；
     *  - 列自带 options（枚举型）→ 下拉筛选；
     *  - 日期 / 时间类字段（created_at / updated_at / *_at / date / time 等）：时间段选择；
     *  - 其余文本 / 数值字段：文本框（服务端对数值按等值、文本按模糊匹配）。
     * 操作列、纯展示 / 聚合列（无真实字段）、关系列默认跳过，避免产出无效控件。
     * 已显式声明于 $existing（filter_bar）的字段不再重复生成，保留业务侧定制筛选。
     *
     * @param  array<int|string, mixed>  $columns  列定义
     * @param  array<int, array<string, mixed>>  $existing  已显式声明的筛选控件（按 name 去重）
     * @return array<int, array<string, mixed>> 过滤工具栏控件配置
     */
    protected function buildAutoFilterBar(array $columns, array $existing = []): array
    {
        $controls = [];
        $declared = [];
        foreach ($existing as $c) {
            if (is_array($c) && isset($c['name'])) {
                $declared[strtolower((string) $c['name'])] = true;
            }
        }
        // 日期 / 时间字段名特征（命中即渲染时间段选择器）
        $dateRe = '/^(?:.*_at|.*_time|created|updated|deleted|expiration_at|expired_at|birthday|date|time)$/i';
        // 无真实数据库字段、仅作展示 / 聚合 / 关系的列（跳过，避免无效筛选控件）
        $skipKeys = ['actions', 'groups', 'parent', 'roles', 'admin_count', 'children'];

        foreach ($columns as $key => $def) {
            if (! is_array($def)) {
                continue;
            }
            if (isset($def['actions']) || in_array($key, $skipKeys, true)) {
                continue;
            }
            if (array_key_exists('filter', $def) && $def['filter'] === false) {
                continue;
            }
            $field = (string) ($def['key'] ?? $def['field'] ?? $key);
            if (isset($declared[strtolower($field)])) {
                continue;
            }
            $label = (string) ($def['label'] ?? $def['key'] ?? $key);

            // 显式 filter 元信息优先（开发者可声明 select / radio / daterange 等）
            if (isset($def['filter']) && is_array($def['filter']) && $def['filter'] !== []) {
                $ctl = $def['filter'];
                $ctl['name'] = $ctl['name'] ?? $field;
                $ctl['label'] = $ctl['label'] ?? $label;
                $controls[] = $ctl;

                continue;
            }
            // 列自带 options（枚举型）→ 下拉筛选
            if (! empty($def['options']) && is_array($def['options'])) {
                $controls[] = ['name' => $field, 'label' => $label, 'type' => 'select', 'options' => $def['options']];

                continue;
            }
            // 日期 / 时间类 → 时间段选择
            if (preg_match($dateRe, $field) || in_array((string) ($def['type'] ?? ''), ['date', 'datetime', 'time'], true)) {
                $controls[] = ['name' => $field, 'label' => $label, 'type' => 'daterange'];

                continue;
            }
            // 其余 → 文本框（服务端对数值等值匹配、文本模糊匹配）
            $controls[] = ['name' => $field, 'label' => $label, 'type' => 'text', 'placeholder' => '搜索'.$label];
        }

        return $controls;
    }

    /** 递归渲染树形过滤控件 */
    protected function renderTreeFilter(array $nodes, string $tableId, string $name, int $depth = 0): string
    {
        $html = '';
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            $v = (string) ($node['value'] ?? '');
            $t = (string) ($node['label'] ?? $v);
            $cid = 'xf-tree-'.$this->escape($tableId.'-'.$name.'-'.$v);
            $children = $node['children'] ?? [];
            $html .= '<div class="xf-tree-node'.($depth ? ' ps-3' : '').'">'
                .'<div class="form-check m-0">'
                .'<input type="checkbox" class="form-check-input xf-tree-leaf" value="'.$this->escape($v).'" id="'.$cid.'">'
                .'<label class="form-check-label small" for="'.$cid.'">'.$this->escape($t).'</label>'
                .($children ? ' <i class="ti ti-chevron-down xf-tree-toggle small"></i>' : '')
                .'</div>';
            if ($children) {
                $html .= '<div class="xf-tree-children">'.$this->renderTreeFilter($children, $tableId, $name, $depth + 1).'</div>';
            }
            $html .= '</div>';
        }

        return $html;
    }

    /** 按钮映射：字符串简写 => DataTables 按钮配置（refresh/colvis/fullscreen 为包内扩展按钮） */
    protected function mapButton(mixed $b): array
    {
        if (! is_string($b)) {
            return (array) $b;
        }
        // 包内扩展按钮（由 xfadmin.js 转换为带 action 的真实按钮）
        if (in_array($b, ['refresh', 'fullscreen', 'density'], true)) {
            return ['xfButton' => $b, 'className' => 'btn btn-sm btn-secondary xf-btn-'.$b];
        }
        // DataTables 原生导出/列显隐按钮（需 datatables 资源的 buttons.html5 / print）
        $map = [
            'copy' => ['extend' => 'copyHtml5',   'text' => '<i class="ti ti-copy"></i> 复制',     'className' => 'btn btn-soft-secondary btn-sm'],
            'csv' => ['extend' => 'csvHtml5',    'text' => '<i class="ti ti-file-text"></i> CSV', 'className' => 'btn btn-soft-secondary btn-sm'],
            'excel' => ['extend' => 'excelHtml5',  'text' => '<i class="ti ti-file-spreadsheet"></i> Excel', 'className' => 'btn btn-soft-success btn-sm'],
            'pdf' => ['extend' => 'pdfHtml5',    'text' => '<i class="ti ti-file-type-pdf"></i> PDF', 'className' => 'btn btn-soft-danger btn-sm'],
            // 注意：DataTables 打印按钮的类型名是 print（不存在 printHtml5，误用会抛
            // “Cannot extend unknown button type: printHtml5” 导致整表初始化失败）
            'print' => ['extend' => 'print',       'text' => '<i class="ti ti-printer"></i> 打印',  'className' => 'btn btn-soft-info btn-sm'],
            'colvis' => ['extend' => 'colvis',      'text' => '<i class="ti ti-columns"></i> 列显示', 'className' => 'btn btn-soft-secondary btn-sm', 'columns' => ':not(.no-export)'],
        ];
        if (array_key_exists($b, $map)) {
            return $map[$b];
        }

        // 未知 key 作为自定义集合按钮
        return ['extend' => 'collection', 'text' => $b, 'className' => 'btn btn-soft-secondary btn-sm'];
    }

    /** 行间距密度：density='compact' 时追加紧凑类（由 xfadmin.css 收紧单元格内边距） */
    protected function tableClass(): string
    {
        $cls = parent::tableClass();
        // xf-datatable：本组件专属标识类，xfadmin.css 的 DataTable 样式均作用域于此，
        // 避免污染页面内其它 .table 表格。
        $cls .= ' xf-datatable';
        // 与模板一致：模板所有 DataTable 均为 `table table-striped dt-responsive align-middle mb-0`
        $cls .= ' mb-0';
        // 行明细展开与响应式展开都占用首列，二者互斥；启用明细时不输出 dt-responsive 类
        if ($this->get('responsive') && ! $this->get('row_detail')) {
            $cls .= ' dt-responsive';
        }
        // 行间距密度：只追加密度类，内边距由 xfadmin.css 的 --xf-cell-pad-* 变量统一驱动
        $density = $this->get('density') ?? 'default';
        if ($density === 'compact') {
            $cls .= ' xf-dt-compact';
        } elseif ($density === 'comfortable') {
            $cls .= ' xf-dt-comfortable';
        }

        return $cls;
    }
}
