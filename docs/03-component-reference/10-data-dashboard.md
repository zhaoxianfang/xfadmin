# 业务组件（五）仪表盘 · 模块 · 通用

> 仪表盘网格、小部件、指标卡、分析报表、设置中心、模块导航/网格、API 密钥、应用管理与导入导出。

<!-- 本文件由 `php tools/gen_component_docs.php` 自动生成，请勿手工编辑组件参数表；
     如需修改请改源码注释后重新生成。章节说明可手工维护。 -->

## 目录

- [`widget`](#widget) — 通用小部件卡（标题+内容+数值）
- [`metricCard`](#metriccard) — 迷你指标卡（数字+图标+同比）
- [`statMiniSparkline`](#statminisparkline) — 迷你指标+火花线（数字+趋势迷你图）
- [`widgetsDashboard`](#widgetsdashboard) — 小部件仪表盘（多 widget 汇总）
- [`analyticsDashboard`](#analyticsdashboard) — 数据分析仪表盘（多图表汇总）
- [`dashboardGrid`](#dashboardgrid) — 仪表盘网格（可拖拽 widget 布局）
- [`settingsCenter`](#settingscenter) — 设置中心（分组设置入口）
- [`reportPage`](#reportpage) — 报表页（数据报表展示）
- [`moduleNav`](#modulenav) — 模块导航（企业级模块菜单）
- [`moduleGrid`](#modulegrid) — 模块网格（功能模块卡片墙）
- [`apiKeys`](#apikeys) — API 密钥管理（密钥列表+创建/撤销）
- [`appManage`](#appmanage) — 应用管理列表（apps-manage）
- [`importExport`](#importexport) — 数据导入导出面板
- [`statTile`](#stattile) — 迷你统计块（图标+数值+标签）
- [`heatmapGrid`](#heatmapgrid) — 活跃度热力图（周×星期网格+色阶图例）
- [`filterChipBar`](#filterchipbar) — 已选筛选条件标签栏（可逐项移除）

## 本章导读

仪表盘与通用业务组件：可拖拽仪表盘网格、小部件、指标卡、报表、设置中心、模块导航/网格、
API 密钥、应用管理、导入导出。

### 组合范式

```php
echo XfAdmin::dashboardGrid(['widgets' => [
    ['id' => 'w1', 'title' => '销售', 'content' => $chart, 'width' => 8],
    ['id' => 'w2', 'title' => '订单', 'content' => $table, 'width' => 4],
]]);

echo XfAdmin::settingsCenter(['groups' => [...]]);
echo XfAdmin::importExport(['export_url' => '/api/export', 'import_url' => '/api/import',
                          'formats' => ['csv', 'xlsx']]);
```

### 约定与陷阱

- `importExport` 的 `formats` 默认 `[]`（因数组并集合并特性），使用 `export_url` 简写时**必须显式传**；
- `dashboardGrid` 拖拽依赖 SortableJS / Muuri（按配置自动加载）；
- `settingsCenter` 的分组表单需自行接保存端点。


---

### `widget`

通用小部件卡（标题+内容+数值）。

> **类**：`zxf\XfAdmin\Components\Data\Widget`
> **文件**：`src/Components/Data/Widget.php`（65 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::widget([
    'style'   => 'icon',          // icon|progress|chart|minimal
    'title'   => '总营收',
    'value'   => '¥52,000',
    'icon'    => 'ti ti-currency-yen',
    'variant' => 'primary',
    'trend'   => ['value' => '8.2%', 'up' => true, 'text' => '较上周'],
    'progress'=> 72,             // style=progress 时
    'footer'  => null,
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::widget([
    'style' => 'icon',
    'title' => '',
    'value' => '',
    'icon' => null,
    'variant' => 'primary',
    'trend' => null,
    'progress' => null,
    'footer' => null,
]);
```

</details>

> **渲染骨架**：主要 class `card-body` `d-flex` `align-items-center` `justify-content-between` `text-muted` `progress` `mt-3` `mt-2`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `style` | string | `'icon'` | 附加到根元素的内联样式；可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染 |
| `title` | string | `''` | 标题文本（部分组件为弹窗/tooltip 标题）；源码用法：`$html .= '<p class="text-muted mb-0">'.$this->escape($this->get('title')).'</p>';` |
| `value` | string | `''` | 当前值（表单控件值 / 展示数值）；源码用法：`$html .= '<h4 class="mb-1">'.$this->escape($this->get('value')).'</h4>';` |
| `icon` | mixed | `null` | Tabler 图标 class，如 `ti ti-user`；可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染 |
| `variant` | string | `'primary'` | 可选值：`primary` / `secondary` / `success` / `danger` / `warning` / `info` / `light` / `dark` / `link` |
| `trend` | mixed | `null` | 趋势值（正/负）；可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染 |
| `progress` | mixed | `null` | 进度百分比（0-100）；为 `null` 时不渲染该区块 |
| `footer` | mixed | `null` | 底部内容（原样输出）；**内容槽位**：`raw()` 原样输出（可传 HTML / 组件 / 闭包 / 数组）；可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染 |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `metricCard`

迷你指标卡（数字+图标+同比）。

> **类**：`zxf\XfAdmin\Components\Data\MetricCard`
> **文件**：`src/Components/Data/MetricCard.php`（100 行）
> **依赖插件**：`echarts`

**用法示例**

```php
XfAdmin::metricCard([
    'title'    => '总收入',                 // 指标名称
    'value'    => 368425,                  // 指标数值（数字时自动滚动计数）
    'prefix'   => '¥',                     // 数值前缀（货币符号等）
    'suffix'   => '',                      // 数值后缀（%、单 等）
    'decimals' => 0,                       // 计数动画保留小数位
    'trend'    => 12.5,                    // 变化率（正数=上升绿色，负数=下降红色；null 不显示）
    'trend_text' => '较上周',               // 变化率说明文字
    'chart'    => 'donut',                 // 迷你图类型：donut|pie|bar|area|line|null
    'data'     => [40, 68, 52, 80, 63],    // 迷你图数据（donut/pie 为各扇区值，其余为序列值）
    'labels'   => [],                      // donut/pie 扇区名称（可选）
    'color'    => '#3e60d5',               // 迷你图主色
    'icon'     => 'ti ti-coin',            // 左上角图标（无 chart 时展示更醒目）
    'footer'   => null,                    // 底部附加 HTML（如链接）
    'url'      => null,                    // 整卡跳转链接
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::metricCard([
    'title' => '',
    'value' => 0,
    'prefix' => '',
    'suffix' => '',
    'decimals' => 0,
    'trend' => null,
    'trend_text' => '较上周',
    'chart' => 'donut',
    'data' => [],
    'labels' => [],
    'color' => '#3e60d5',
    'icon' => null,
    'footer' => null,
    'url' => null,
]);
```

</details>

**数据结构**（数组元素可用键，由源码 `foreach` 解析）

- `data[]`：图表数值数组（配合 `chart` 类型：donut/pie/bar/line/area）
- `labels[]`：与 `data` 一一对应的标签数组

> **渲染骨架**：主要 class `xf-count` `xf-metric-chart` `avatar-lg` `d-flex` `align-items-center` `justify-content-center` `rounded` `bg-primary-subtle`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `title` | string | `''` | 标题文本（部分组件为弹窗/tooltip 标题）；源码用法：`.$this->escape($this->get('title')).'</h5>'` |
| `value` | int | `0` | 当前值（表单控件值 / 展示数值）；源码用法：`$value = $this->get('value');` |
| `prefix` | string | `''` |  |
| `suffix` | string | `''` | 后缀文本 |
| `decimals` | int | `0` |  |
| `trend` | mixed | `null` | 趋势值（正/负）；源码用法：`$trend = $this->get('trend');` |
| `trend_text` | string | `'较上周'` | 趋势说明文案（如「较上周」） |
| `chart` | string | `'donut'` | 图表配置（类型 / 数据 / 颜色）；可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染 |
| `data` | array | `[]` | 数据数组（行数据 / 图表数据） |
| `labels` | array | `[]` | 标签或文案数组（组件语义不同：按钮文案 / 单位文案 / 图表标签） |
| `color` | string | `'#3e60d5'` | 颜色值（#hex / rgb() / 具名色） |
| `icon` | mixed | `null` | Tabler 图标 class，如 `ti ti-user`；可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染 |
| `footer` | mixed | `null` | 底部内容（原样输出）；**内容槽位**：`raw()` 原样输出（可传 HTML / 组件 / 闭包 / 数组）；可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染；为 `null` 时不渲染该区块 |
| `url` | mixed | `null` | 链接地址（自动做安全协议校验）；URL：经协议白名单校验（拦截 `javascript:` 等） |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `statMiniSparkline`

迷你指标+火花线（数字+趋势迷你图）。

> **类**：`zxf\XfAdmin\Components\Data\StatMiniSparkline`
> **文件**：`src/Components/Data/StatMiniSparkline.php`（97 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::statMiniSparkline([
    'label' => '月活跃用户',
    'value' => '12,480',
    'delta' => 12.5,          // 正涨 / 负跌
    'series' => [10, 14, 12, 18, 16, 22, 20, 26],
    'variant' => 'primary',
    'icon' => 'ti ti-users',
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::statMiniSparkline([
    'label' => '',
    'value' => '',
    'delta' => null,
    'series' => [],
    'variant' => 'primary',
    'icon' => null,
]);
```

</details>

> **渲染骨架**：主要 class `card-body` `d-flex` `align-items-end` `justify-content-between`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `label` | string | `''` | 标签文案（表单字段标签 / 按钮文案）；源码用法：`$label = $this->get('label');` |
| `value` | string | `''` | 当前值（表单控件值 / 展示数值）；源码用法：`$value = $this->get('value');` |
| `delta` | mixed | `null` | 源码用法：`$delta = $this->get('delta');` |
| `series` | array | `[]` | 图表数据系列 |
| `variant` | string | `'primary'` | 可选值：`primary` / `secondary` / `success` / `danger` / `warning` / `info` / `light` / `dark` / `link` |
| `icon` | mixed | `null` | Tabler 图标 class，如 `ti ti-user`；源码用法：`$icon = $this->get('icon');` |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `widgetsDashboard`

小部件仪表盘（多 widget 汇总）。

> **类**：`zxf\XfAdmin\Components\Data\WidgetsDashboard`
> **文件**：`src/Components/Data/WidgetsDashboard.php`（257 行）
> **依赖插件**：`echarts`

**用法示例**

```php
XfAdmin::widgetsDashboard([
    'widgets' => ['stats', 'charts', 'messages', 'activity', 'tasks', 'calendar'],
    'currency' => '¥',
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::widgetsDashboard([
    // widgets
    'widgets' => [
        'stats',
        'charts',
        'messages',
        'activity',
        'tasks',
    ],
    'currency' => '¥',
]);
```

</details>

**数据结构**（数组元素可用键，由源码 `foreach` 解析）

- `widgets[]`：`title`、`content`（组件或 HTML）、`width`（栅格宽度）

> **渲染骨架**：主要 class `row` `g-3` `col-lg-4` `col-lg-8`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `widgets` | array | `['stats', 'charts', 'messages', 'activity', 'tasks']` | 数组结构（见「全参数示例」） |
| `currency` | string | `'¥'` | 货币符号 |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `analyticsDashboard`

数据分析仪表盘（多图表汇总）。

> **类**：`zxf\XfAdmin\Components\Data\AnalyticsDashboard`
> **文件**：`src/Components/Data/AnalyticsDashboard.php`（99 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::analyticsDashboard([
    'stats' => [
        ['title' => 'Today\'s Sales', 'value' => '$8,852', 'icon' => 'ti-currency-dollar', 'color' => 'primary', 'change' => 20],
        ['title' => 'Visitors', 'value' => '8,549', 'icon' => 'ti-users', 'color' => 'success', 'change' => -2],
        ['title' => 'Conversion', 'value' => '4.48%', 'icon' => 'ti-trending-up', 'color' => 'warning', 'change' => 8],
        ['title' => 'Bounce Rate', 'value' => '42.2%', 'icon' => 'ti-activity', 'color' => 'danger', 'change' => -5],
    ],
    'recentActivity' => [
        ['user' => 'John D.', 'action' => 'completed purchase', 'target' => '#ORD-5001', 'time' => '2 min ago', 'icon' => 'ti-shopping-cart', 'color' => 'primary'],
        ...
    ],
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::analyticsDashboard([
    'stats' => [],
    'recentActivity' => [],
]);
```

</details>

**数据结构**（数组元素可用键，由源码 `foreach` 解析）

- `stats[]` 元素键：`color`（默认 `primary`）、`icon`（默认 `ti-trending-up`）、`change`、`title`、`value`
- `recentActivity[]` 元素键：`color`（默认 `primary`）、`icon`（默认 `ti-activity`）、`user`、`action`、`target`、`time`

> **渲染骨架**：主要 class `row` `g-4` `col-lg-8` `card` `card-header` `card-body` `text-center` `py-5`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `stats` | array | `[]` | 统计指标数组（如 `[['value'=>..,'label'=>..]]`） |
| `recentActivity` | array | `[]` | 最近活动列表 |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `dashboardGrid`

仪表盘网格（可拖拽 widget 布局）。

> **类**：`zxf\XfAdmin\Components\Data\DashboardGrid`
> **文件**：`src/Components/Data/DashboardGrid.php`（87 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::dashboardGrid([
    'stats' => [
        ['title' => '今日销售额', 'value' => '¥8,852', 'icon' => 'ti-currency-dollar', 'variant' => 'primary', 'trend' => 20],
        ...
    ],
    'charts' => [
        ['title' => '运营趋势', 'width' => 8, 'body' => XfAdmin::apexChart([...])],
        ['title' => '用户构成', 'width' => 4, 'body' => XfAdmin::apexChart([...])],
    ],
    'bottom' => XfAdmin::tabs([...]),   // 底部标签页（可空）
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::dashboardGrid([
    'stats' => [],
    'charts' => [],
    'bottom' => '',
]);
```

</details>

**数据结构**（数组元素可用键，由源码 `foreach` 解析）

- `stats[]` 元素键：`variant`（默认 `primary`）、`icon`（默认 `ti-chart-line`）、`trend`、`title`、`value`
- `charts[]` 元素键：`width`、`body`、`title`

> **渲染骨架**：主要 class `row` `g-3` `mb-3` `card` `h-100` `card-header` `card-body` `mt-3`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `stats` | array | `[]` | 统计指标数组（如 `[['value'=>..,'label'=>..]]`） |
| `charts` | array | `[]` | 多个图表配置数组 |
| `bottom` | string | `''` | 底部内容 / 底部间距 |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `settingsCenter`

设置中心（分组设置入口）。

> **类**：`zxf\XfAdmin\Components\Data\SettingsCenter`
> **文件**：`src/Components/Data/SettingsCenter.php`（59 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::settingsCenter([
    'title'  => '系统设置',
    'groups' => [
        [
            'id'     => 'general',                      // 锚点 id
            'icon'   => 'ti-settings',                 // 左侧图标
            'label'  => '常规',
            'title'  => '常规设置',                    // 右侧面板标题
            'desc'   => '站点基础信息',
            'body'   => XfAdmin::form([...]),          // 右侧内容（组件/HTML）
        ],
        ...
    ],
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::settingsCenter([
    'title' => '设置',
    'groups' => [],
]);
```

</details>

**数据结构**（数组元素可用键，由源码 `foreach` 解析）

- `groups[]` 元素键：`id`、`label`、`icon`（默认 `ti-circle`）、`title`、`desc`、`body`

> **渲染骨架**：主要 class `d-flex` `justify-content-between` `align-items-center` `mb-3` `card-header` `card-body` `row` `col-md-3`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `title` | string | `'设置'` | 标题文本（部分组件为弹窗/tooltip 标题） |
| `groups` | array | `[]` | 分组数据（下拉分组 / 权限分组 / 设置分组） |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `reportPage`

报表页（数据报表展示）。

> **类**：`zxf\XfAdmin\Components\Data\ReportPage`
> **文件**：`src/Components/Data/ReportPage.php`（58 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::reportPage([
    'title'    => '销售报表',
    'filters'  => XfAdmin::form([...]),                 // 筛选栏表单
    'charts'   => [
        ['title' => '趋势', 'width' => 12, 'body' => XfAdmin::apexChart([...])],
        ['title' => '构成', 'width' => 6,  'body' => XfAdmin::apexChart([...])],
        ['title' => '排行', 'width' => 6,  'body' => XfAdmin::apexChart([...])],
    ],
    'table'    => XfAdmin::dataTable([...]),            // 底部明细表
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::reportPage([
    'title' => '报表',
    'filters' => '',
    'charts' => [],
    'table' => '',
]);
```

</details>

**数据结构**（数组元素可用键，由源码 `foreach` 解析）

- `charts[]` 元素键：`width`、`body`、`title`

> **渲染骨架**：主要 class `d-flex` `justify-content-between` `align-items-center` `mb-3` `card` `card-body` `row` `g-3`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `title` | string | `'报表'` | 标题文本（部分组件为弹窗/tooltip 标题） |
| `filters` | string | `''` | 过滤条件定义 |
| `charts` | array | `[]` | 多个图表配置数组 |
| `table` | string | `''` | 关联表格 id 或表格配置 |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `moduleNav`

模块导航（企业级模块菜单）。

> **类**：`zxf\XfAdmin\Components\Data\ModuleNav`
> **文件**：`src/Components/Data/ModuleNav.php`（67 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::moduleNav([
    'items'   => [
        ['label' => '概览', 'url' => '/admin/app/crm', 'active' => true],
        ['label' => '线索', 'url' => '/admin/app/crm/leads'],
    ],
    'type'    => 'pills',          // pills(默认) | tabs | underline
    'align'   => 'start',          // start(默认) | center | end
    'class'   => 'xf-module-subnav',
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::moduleNav([
    'items' => [],
    'sections' => [],
    'type' => 'pills',    // pills | tabs | underline
    'align' => 'start',    // start | center | end
    'class' => 'xf-module-subnav',
    'id' => null,
]);
```

</details>

**数据结构**（数组元素可用键，由源码 `foreach` 解析）

- `sections[]` 元素键：`items`、`title`

> **渲染骨架**：主要 class `text-muted` `small` `fw-semibold` `mb-1`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `items` | array | `[]` | 条目数组（结构见各组件说明）；源码用法：`$items = $this->get('items');` |
| `sections` | array | `[]` | 分区数组；源码用法：`$sections = $this->get('sections');` |
| `type` | string | `'pills'` | 枚举白名单 `'pills', 'tabs', 'underline'` |
| `align` | string | `'start'` | 枚举白名单 `'start', 'center', 'end'`；可选值：`start` / `center` / `end` |
| `class` | string | `'xf-module-subnav'` | 附加到根元素的自定义 class |
| `id` | mixed | `null` | 根元素 id（留空自动生成唯一 id） |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `moduleGrid`

模块网格（功能模块卡片墙）。

> **类**：`zxf\XfAdmin\Components\Data\ModuleGrid`
> **文件**：`src/Components/Data/ModuleGrid.php`（69 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::moduleGrid([
    'sections' => [
        '内容与创作' => [
            ['name' => '博客', 'desc' => '...', 'icon' => 'ti ti-article', 'url' => '/admin/app/blog'],
            ...
        ],
        '营销与客户' => [ ... ],
    ],
    'columns'  => 3,   // 每分区每行卡片数（手机 1 / 平板 2 / 桌面 columns）
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::moduleGrid([
    'sections' => [],
    'columns' => 4,    // 桌面列数
    'title' => '',
    'subtitle' => '',
    'class' => '',
    'id' => null,
]);
```

</details>

> **渲染骨架**：主要 class `card` `border` `h-100` `hover-shadow` `card-body` `d-flex` `align-items-center` `mb-2`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `sections` | array | `[]` | 分区数组；源码用法：`$sections = $this->get('sections');` |
| `columns` | int | `4` | 桌面列数 |
| `title` | string | `''` | 标题文本（部分组件为弹窗/tooltip 标题）；可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染；为 `null` 时不渲染该区块 |
| `subtitle` | string | `''` | 副标题文本；可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染；为 `null` 时不渲染该区块 |
| `class` | string | `''` | 附加到根元素的自定义 class |
| `id` | mixed | `null` | 根元素 id（留空自动生成唯一 id） |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `apiKeys`

API 密钥管理（密钥列表+创建/撤销）。

> **类**：`zxf\XfAdmin\Components\Data\ApiKeys`
> **文件**：`src/Components/Data/ApiKeys.php`（100 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::apiKeys([
    'items' => [
        ['name' => '生产环境', 'key' => 'sk-live-xxxx', 'created' => '2026-01-01', 'last_used' => '2天前'],
    ],
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::apiKeys([
    'items' => [],    // 条目数组（结构见各组件说明）
    'reveal' => true,
    'regenerate' => true,
]);
```

</details>

**数据结构**（数组元素可用键，由源码 `foreach` 解析）

- `items[]` 元素键：`key`、`name`、`created`、`last_used`

> **渲染骨架**：主要 class `table-responsive` `table` `table-nowrap` `align-middle` `mb-0`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `items` | array | `[]` | 条目数组（结构见各组件说明）；源码用法：`$items = array_values((array) $this->get('items'));` |
| `reveal` | bool | `true` | 源码用法：`$reveal = $this->get('reveal');` |
| `regenerate` | bool | `true` | 源码用法：`$regen = $this->get('regenerate');` |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `appManage`

应用管理列表（apps-manage）。

> **类**：`zxf\XfAdmin\Components\Data\AppManage`
> **文件**：`src/Components/Data/AppManage.php`（197 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::appManage([
    'stats' => [
        ['title' => 'Total Apps', 'value' => '128', 'icon' => 'ti-apps', 'color' => 'primary', 'change' => '+12%'],
        ['title' => 'Active Users', 'value' => '8,549', 'icon' => 'ti-users', 'color' => 'success', 'change' => '+5.3%'],
        ['title' => 'Revenue', 'value' => '$24.8k', 'icon' => 'ti-chart-bar', 'color' => 'warning', 'change' => '+18.2%'],
        ['title' => 'Downtime', 'value' => '0.02%', 'icon' => 'ti-activity', 'color' => 'danger', 'change' => '-0.3%'],
    ],
    'apps' => [
        ['name' => 'App Name', 'icon' => 'ti-brand-slack', 'color' => 'primary', 'status' => 'active', 'description' => 'An amazing application for your daily needs.', 'users' => 1250, 'rating' => 4.8],
        // ...
    ],
    'maxApps' => 10,
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::appManage([
    'stats' => [],
    'apps' => [],
    'maxApps' => 10,
    'search' => '',
]);
```

</details>

**数据结构**（数组元素可用键，由源码 `foreach` 解析）

- `stats[]` 元素键：`color`（默认 `primary`）、`icon`（默认 `ti-apps`）、`title`、`value`、`change`
- `apps[]` 元素键：`name`、`icon`（默认 `ti-brand-slack`）、`color`（默认 `primary`）、`status`（默认 `active`）、`description`、`users`、`rating`、`image`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `stats` | array | `[]` | 统计指标数组（如 `[['value'=>..,'label'=>..]]`） |
| `apps` | array | `[]` | 应用列表（应用启动器） |
| `maxApps` | int | `10` | 最多显示的应用数量 |
| `search` | string | `''` | 是否启用搜索 |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `importExport`

数据导入导出面板。

> **类**：`zxf\XfAdmin\Components\Data\ImportExport`
> **文件**：`src/Components/Data/ImportExport.php`（126 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::importExport([
    'exports' => [
        ['label' => 'CSV',  'format' => 'csv',  'url' => '/admin/users/export?fmt=csv'],
        ['label' => 'Excel','format' => 'xlsx', 'url' => '/admin/users/export?fmt=xlsx'],
        ['label' => 'JSON', 'format' => 'json', 'url' => '/admin/users/export?fmt=json'],
    ],
    // 简写：export_url + formats 自动生成上述 exports
    // 'export_url' => '/admin/users/export?fmt=', 'formats' => ['csv','xlsx','json'],
    'import' => [
        'url'    => '/admin/users/import',
        'accept' => '.csv,.xlsx',
        'title'  => '导入用户',
    ],
    'csrf' => csrf_field(),   // 宿主注入隐藏域（如 Laravel csrf_field()）
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::importExport([
    'exports' => [],    // [['label','format','url']]
    'export_url' => '',    // 简写基址
    'formats' => [],    // 简写格式列表（默认空；使用 export_url 简写时必须显式传 formats）
    'import' => null,    // null | ['url','accept','title']
    'export_label' => '导出',
    'import_label' => '导入',
    'csrf' => '',    // 宿主注入的隐藏域 HTML（如 csrf_field()）
    'class' => '',
    'id' => null,
]);
```

</details>

**数据结构**（数组元素可用键，由源码 `foreach` 解析）

- `exports[]` 元素键：`url`、`format`、`label`

> **渲染骨架**：主要 class `dropdown-item` `btn-group` `dropdown-menu` `modal` `fade` `modal-dialog` `modal-content` `modal-header`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `exports` | array | `[]` | [['label','format','url']] |
| `export_url` | string | `''` | 简写基址 |
| `formats` | array | `[]` | 简写格式列表（默认空；使用 export_url 简写时必须显式传 formats） |
| `import` | mixed | `null` | null \| ['url','accept','title'] |
| `export_label` | string | `'导出'` | 源码用法：`.'<i class="ti ti-download"></i> '.$this->escape($this->get('export_label')).'</button>'` |
| `import_label` | string | `'导入'` | 源码用法：`.'<i class="ti ti-upload"></i> '.$this->escape($this->get('import_label')).'</button>'` |
| `csrf` | string | `''` | 宿主注入的隐藏域 HTML（如 csrf_field()） |
| `class` | string | `''` | 附加到根元素的自定义 class；源码用法：`'class' => Html::cls('xf-importexport d-flex align-items-center gap-2 flex-wrap', $th…` |
| `id` | mixed | `null` | 根元素 id（留空自动生成唯一 id） |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `statTile`

迷你统计块（图标+数值+标签）。

> **类**：`zxf\XfAdmin\Components\Data\StatTile`
> **文件**：`src/Components/Data/StatTile.php`（66 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::statTile([
    'label'  => '待处理订单',
    'value'  => 128,
    'icon'   => 'ti ti-clock',
    'variant'=> 'warning',    // primary|success|warning|danger|info|secondary
    'trend'  => 8.5,          // 可选变化率（%），显示趋势徽标
    'url'    => '/admin/orders?status=pending',   // 可选点击跳转
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::statTile([
    'label' => '',
    'value' => '',
    'icon' => null,
    'variant' => 'primary',
    'trend' => null,
    'url' => null,
    'hint' => null,
]);
```

</details>

> **渲染骨架**：主要 class `min-w-0` `fw-bold` `fs-5` `lh-1` `text-muted` `small` `text-truncate` `mt-1`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `label` | string | `''` | 标签文案（表单字段标签 / 按钮文案） |
| `value` | string | `''` | 当前值（表单控件值 / 展示数值） |
| `icon` | mixed | `null` | Tabler 图标 class，如 `ti ti-user`；源码用法：`$icon = $this->iconClass($this->get('icon'));` |
| `variant` | string | `'primary'` | 可选值：`primary` / `secondary` / `success` / `danger` / `warning` / `info` / `light` / `dark` / `link` |
| `trend` | mixed | `null` | 趋势值（正/负）；源码用法：`if (is_numeric($this->get('trend'))) {` |
| `url` | mixed | `null` | 链接地址（自动做安全协议校验） |
| `hint` | mixed | `null` | 输入框下方提示文本 |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `heatmapGrid`

活跃度热力图（周×星期网格+色阶图例）。

> **类**：`zxf\XfAdmin\Components\Data\HeatmapGrid`
> **文件**：`src/Components/Data/HeatmapGrid.php`（152 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::heatmapGrid([
    'cells' => [
        ['label' => '2026-01-05', 'value' => 3],
        ['label' => '2026-01-06', 'value' => 0],
        // ……
    ],
    'columns'  => 7,          // 每行几格（按周展示就是 7）
    'max'      => null,       // 色阶上限；null 时取数据最大值
    'levels'   => 4,          // 色阶档数（0 = 无数据，1..4 由浅到深）
    'weekdays' => ['一','二','三','四','五','六','日'],  // 列标题（传 null 不显示）
    'row_labels' => null,     // 行标题（如 ['第1周','第2周']），长度可少于行数
    'legend'   => true,       // 是否显示右下角色阶图例
    'unit'     => '次',       // 图例与提示里的单位
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::heatmapGrid([
    'cells' => [],
    'columns' => 7,
    'max' => null,
    'levels' => 4,
    // weekdays
    'weekdays' => [
        '一',
        '二',
        '三',
        '四',
        '五',
        '六',
        '日',
    ],
    'row_labels' => null,
    'legend' => true,
    'unit' => '',
    'empty' => '暂无数据',
]);
```

</details>

> **渲染骨架**：主要 class `text-muted` `xf-heatmap-head` `xf-heatmap-corner` `xf-heatmap-head-cell` `xf-heatmap-body` `xf-heatmap-row` `xf-heatmap-row-label` `xf-heatmap-grid-cell`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `cells` | array | `[]` |  |
| `columns` | int | `7` | 列定义数组 |
| `max` | mixed | `null` | 最大值；源码用法：`$maxValue = is_numeric($this->get('max')) ? (float) $this->get('max') : max($values ?…` |
| `levels` | int | `4` |  |
| `weekdays` | array | `['一', '二', '三', '四', '五', '六', …]` | 数组结构（见「全参数示例」） |
| `row_labels` | mixed | `null` |  |
| `legend` | bool | `true` | 可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染 |
| `unit` | string | `''` |  |
| `empty` | string | `'暂无数据'` | 空数据提示文案 |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

---

### `filterChipBar`

已选筛选条件标签栏（可逐项移除）。

> **类**：`zxf\XfAdmin\Components\Data\FilterChipBar`
> **文件**：`src/Components/Data/FilterChipBar.php`（59 行）
> **依赖插件**：无

**用法示例**

```php
XfAdmin::filterChipBar([
    'items' => [
        ['label' => '状态：启用', 'key' => 'status', 'value' => '1'],
        ['label' => '部门：研发部', 'key' => 'dept', 'value' => 'dev'],
    ],
    'show_clear' => true,
    'clear_text' => '清空筛选',
]);
```

<details><summary><b>全参数示例</b>（点击展开：列出该组件全部可配置参数，值均为默认值）</summary>

```php
echo XfAdmin::filterChipBar([
    'items' => [],
    'show_clear' => true,
    'clear_text' => '清空筛选',
    'empty_text' => '暂无筛选条件',
    'variant' => 'soft-primary',
]);
```

</details>

> **渲染骨架**：主要 class `text-muted` `small`

**配置参数**

| 参数 | 类型 | 默认值 | 说明 |
|---|---|---|---|
| `items` | array | `[]` | 条目数组（结构见各组件说明） |
| `show_clear` | bool | `true` | 可选：非空 / 真值时渲染对应区块；为空 / false 时不渲染；为 `null` 时不渲染该区块 |
| `clear_text` | string | `'清空筛选'` |  |
| `empty_text` | string | `'暂无筛选条件'` |  |
| `variant` | string | `'soft-primary'` | 枚举白名单 `             'primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark',             'soft-primary', 'soft-secondary', 'soft-success', 'soft-danger', 'soft-warning', 'soft-info',         `；可选值：`primary` / `secondary` / `success` / `danger` / `warning` / `info` / `light` / `dark` / `link` |

> 说明：`defaults()` 中以数组 `+` 合并的公共字段（如表单类的 `name`/`label`/`value`）见各组件所属基类说明；「内容槽位」原样输出 HTML，「文本槽位」自动转义。

