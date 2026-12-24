# 链式 API 与组合（Fluent / Schema / Column / Action）

本篇介绍四个能力层：Fluent API、Schema 组合、Column 列抽象、Action 动作抽象。它们的设计目标一致：**让组件能最小化拆分、最大化组装，并且在链式调用、嵌套调用、包含调用三种形态下都不冲突、不互相干扰。**

设计参照 Filament 的 schema 与 Backpack 的 button 抽象，并提供本包的「数组配置 + 链式属性」双写法。

---

## 一、通用 Fluent API（全组件零改动获得）

所有 `Component` 子类都可以直接链式调用其 `defaults()` 中声明的任意键：

```php
echo XfAdmin::card()->title('订单总览')->body($content)->hoverable(true);

$card = XfAdmin::card(['title' => '默认标题']);
$card->title('覆盖标题');       // 写入（等价 ->set('title', ...)）
echo $card->title;              // 读取（等价 ->get('title')）
echo isset($card->title) ? 'y' : 'n';
```

### 通用键（所有组件都可用）

| 链式调用 | 作用 | 等价写法 |
|---|---|---|
| `->id('x')` | 根元素 id | `['id' => 'x']` |
| `->class('mb-3')` | 追加 class（自动去重） | `['class' => 'mb-3']` 或 `->addClass()` |
| `->style('color:red')` | 内联样式（安全净化） | `['style' => 'color:red']` |
| `->attrs([...])` | 批量属性 | `['attrs' => [...]]` |
| `->hidden()` | 不渲染任何内容 | `['hidden' => true]` |
| `->visible(false)` | 不渲染（支持闭包惰性求值） | `['visible' => false]` |
| `->when(fn ($c) => $ok)` | 条件渲染 | `['when' => fn ...]` |
| `->col(6)` / `->col(['md' => 6, 'xl' => 3])` | 响应式栅格包裹 | `['col' => 6]` |

### 为什么是「白名单」而不是万能 `__call`

拼写错误会立即暴露，而不是静默失效：

```php
XfAdmin::card()->titlE('x');
// BadMethodCallException: XfAdmin 组件 ... 不存在配置键 [titlE]，可用链式键：title, subtitle, tools, ...
```

零参调用（`->hidden()`）在「setter / getter」上存在二义性，因此 `hidden` / `visible` / `when` / `col`
定义为**真实方法**（一律视为写入），而其余键的零参调用视为读取。

---

## 二、Schema 组合容器（嵌套 / 包含调用）

`Concerns\HasSchema` 提供了统一的「子组件集合」能力，`UI\Stack` 是第一等公民容器：

```php
// 纵向堆叠（默认）
echo XfAdmin::stack([
    XfAdmin::card(['title' => 'A', 'body' => 'a']),
    XfAdmin::alert(['text' => 'b', 'variant' => 'warning']),
])->gap('gap-4');

// 横向工具条
echo XfAdmin::stack()
    ->direction('row')->gap('gap-2')->align('between')
    ->add(XfAdmin::button(['text' => '保存']))
    ->add(['component' => 'badge', 'options' => ['text' => '草稿']])
    ->add(fn () => '<span>闭包内容</span>')
    ->add('<span>可信 HTML</span>');
```

支持的子组件形态（与 `Component::raw()` 完全一致，因此与全包链路兼容）：

| 形态 | 示例 |
|---|---|
| 组件实例 | `XfAdmin::card([...])` |
| 组件工厂数组 | `['component' => 'card', 'options' => [...]]` |
| 闭包（惰性） | `fn (Component $parent) => '<div>...</div>'` |
| HTML 字符串 | `'<span>原样输出</span>'` |
| 嵌套数组 | `[ $a, [ $b, $c ] ]`（任意深度递归） |

### 具名插槽

```php
$form = XfAdmin::form(['action' => '/save'])
    ->add(XfAdmin::input(['name' => 'title', 'label' => '标题']))
    ->slot('footer', XfAdmin::button(['text' => '保存', 'type' => 'submit']));

$form->hasSlot('footer');   // true
$form->getSlot('footer');   // 原始内容（组件实例）
```

### 自定义组件复用该能力

```php
class MyPanel extends \zxf\XfAdmin\Components\Component
{
    use \zxf\XfAdmin\Components\Concerns\HasSchema;

    protected function defaults(): array
    {
        return ['title' => null, 'gap' => 'gap-3'];
    }

    protected function html(): string
    {
        return '<div class="my-panel">'
            .'<h5>'.$this->escape($this->get('title')).'</h5>'
            .$this->renderSchema(null, ['gap' => $this->stringOpt('gap', 'gap-3')])
            .'</div>';
    }
}

XfAdmin::extend('myPanel', MyPanel::class);
echo XfAdmin::myPanel(['title' => '面板'])->add(XfAdmin::alert(['text' => 'ok']));
```

---

## 三、Column 列抽象（Table / DataTable 同源）

列定义从散落的数组键收敛为可链式、可复用、可单测的对象，**与既有数组写法可任意混排**：

```php
use zxf\XfAdmin\Components\Table\Columns\{TextColumn, BadgeColumn, MoneyColumn, DateColumn, ImageColumn, ActionColumn};

echo XfAdmin::table([
    'data' => $rows,
    'columns' => [
        TextColumn::make('name')->label('姓名')->sortable()->bold(),
        TextColumn::make('remark')->label('备注')->limit(24),
        BadgeColumn::make('status')->label('状态')
            ->colors(['1' => 'success', '0' => 'danger'])
            ->labels(['1' => '启用', '0' => '禁用'])->pill(),
        MoneyColumn::make('amount')->label('金额')->colored(),
        DateColumn::make('created_at')->label('创建时间')->formatDate('Y-m-d')->relative(),
        ImageColumn::make('avatar')->label('头像')->size(40)->circular(),
        ActionColumn::make('op')->label('操作')->actions([
            ['text' => '编辑', 'icon' => 'ti ti-edit', 'href' => '/users/{id}/edit'],
            ['text' => '删除', 'variant' => 'soft-danger', 'url' => '/users/{id}', 'method' => 'DELETE', 'confirm' => '确认删除？'],
        ]),
        'id' => ['label' => 'ID'],   // 旧写法继续可用
    ],
]);
```

要点：

- **同源**：`DataTable extends Table`，两者共用同一条 `columns()` 归一化路径；
  静态表格用服务端 `format`/`cell` 渲染，ajax 表格用 `render`（前端渲染器），
  `BadgeColumn` / `ToggleColumn` / `SwitchColumn` 同时产出两者，保证两种表格视觉一致。
- **双参契约**：`format(fn ($value, $row) => ...)`，只接收值的单参闭包同样可用。
- **安全**：标量一律转义；`ImageColumn` 的地址统一走 `XfAdmin::img()`（危险协议拦截为占位图）；
  `BadgeColumn` 颜色走白名单（`text-bg-*` 不会逃逸出 class 属性）。
- **无障碍**：`<th>` 统一 `scope="col"`，表头文案支持组件实例/闭包。
- **链式键两种写法等价**：`->nameField('x')` 与 `->name_field('x')` 均可；
  布尔型键无参调用即启用（`->external()` 等价 `->external(true)`），读取用 `getOption()`。

### 3.1 单元格内嵌表单元素（FieldColumn 族）

静态 `table` 的单元格可直接承载表单元素 —— 输入框、下拉、开关、多行文本等，
渲染复用表单组件，因此样式、校验态、无障碍接线与表单页完全一致。

```php
use zxf\XfAdmin\Components\Table\Columns\{
    InputColumn, SelectColumn, SwitchColumn, TextareaColumn,
    LinkColumn, TagsColumn, ProgressColumn, AvatarColumn
};

echo XfAdmin::table([
    'data' => $rows,
    'density' => 'compact',
    'columns' => [
        InputColumn::make('name')->placeholder('请输入姓名'),
        SelectColumn::make('status')->options([1 => '启用', 0 => '停用']),
        SwitchColumn::make('enabled')->endpoint('/admin/users/{id}'),   // 变更即提交
        TextareaColumn::make('remark')->rows(2),
        LinkColumn::make('id')->url('/admin/users/{id}')->text('查看')->external(),
        TagsColumn::make('tags')->limit(3),
        ProgressColumn::make('progress')->suffix('%'),
        AvatarColumn::make('avatar')->nameField('nickname')->subField('email'),
    ],
]);
```

**三种模式**

| 模式 | 配置 | 行为 |
|---|---|---|
| 展示 | 默认 | 控件可看可复制，不变更数据 |
| 行内编辑 | `endpoint('/admin/users/{id}/status')` | 变更即向该地址提交；`{id}` 替换为行主键（`pkey`，默认 `id`） |
| 只读 | `readonly()`（文本类）/ `disabled()`（全部） | 控件不可修改 |

**通用参数（`FieldColumn` 基类）**

| 参数 | 类型 | 默认 | 说明 |
|---|---|---|---|
| `size` | string\|null | `'sm'` | 控件尺寸：`sm` / `lg` / `null` |
| `disabled` | bool | `false` | 禁用（`disabled()` 无参即启用） |
| `readonly` | bool | `false` | 只读（文本类控件） |
| `placeholder` | string\|null | `null` | 占位文案 |
| `autocomplete` | string\|null | `'off'` | 浏览器自动填充策略 |
| `endpoint` | string\|null | `null` | 行内编辑提交地址，支持 `{id}` / `{field}` 占位 |
| `method` | string | `'POST'` | 提交方法：`POST` / `PUT` / `PATCH` |
| `submit_field` | string\|null | `null` | 提交字段名（默认取列名） |
| `pkey` | string | `'id'` | 行主键字段名，用于 `{id}` 与 `data-xf-id` |
| `extras` | array | `[]` | 透传给底层表单组件的附加配置（可覆盖任何默认键） |

**各列专有参数**

| 列 | 参数 | 说明 |
|---|---|---|
| `InputColumn` | `type` `min` `max` `step` `mask` `prepend` `append` | 输入框类型与掩码/前后缀 |
| `SelectColumn` | `options` `groups` `multiple` `enhance` `enhance_options` | 下拉选项与增强（select2 / choices） |
| `SwitchColumn` | `on` `off` `variant` `label` | 开关值映射与配色 |
| `TextareaColumn` | `rows` `maxlength` | 多行文本行数 |
| `LinkColumn` | `url` `text` `text_field` `icon` `external` `target` `title` `fallback` | 链接地址模板与文案来源 |
| `TagsColumn` | `variant` `variants` `limit` `pill` `empty` | 标签配色轮换与截断 |
| `ProgressColumn` | `max` `variant` `striped` `show_value` `decimals` `suffix` `height` | 进度满值与自动配色 |
| `AvatarColumn` | `name_field` `image_field` `sub_field` `url` `size` `circle` `fallback_icon` | 头像 + 主副文案 |

⚠️ `FieldColumn` 族作用于**静态 `table`**（服务端产出单元格 HTML）。`dataTable` 的行由前端填充，
请改用列配置 `render`（`input` / `select` / `switch` / `toggle` 等渲染器）—— 两者的
`data-xf-url` / `data-xf-field` / `data-xf-on` 提交契约与视觉完全一致。

### 3.2 单元格密度与内边距

表格内边距由 CSS 变量 `--xf-cell-pad-y` / `--xf-cell-pad-x` 统一驱动，三档密度只改变量值：

```php
XfAdmin::table(['density' => 'compact', ...]);    // 追加 xf-table-compact
XfAdmin::dataTable(['density' => 'comfortable']); // 追加 xf-dt-comfortable
```

| 档位 | 表类 | 纵向 | 横向 |
|---|---|---|---|
| 舒适 | `xf-table-comfortable` / `xf-dt-comfortable` | `.7rem` / `.65rem` | `1rem` / `.85rem` |
| 标准（默认） | 无附加类 | `.5rem` / `.45rem` | `.75rem` / `.55rem` |
| 紧凑 | `xf-table-compact` / `xf-dt-compact` | `.28rem` | `.4rem` |

表头右侧只为排序/筛选图标保留 22px（标题层 `padding-right: 0`），避免双重占位压缩内容宽度。

---

## 四、Action 动作抽象

```php
use zxf\XfAdmin\Components\Actions\Action;

echo Action::make('编辑')->icon('ti ti-edit')->variant('soft-primary')->url('/users/1/edit');

echo Action::make('删除')->variant('soft-danger')
    ->post('/users/1', '确认删除该用户？')
    ->authorize(fn () => $currentUser->can('delete'));
```

- 渲染**一律复用 `Button` 组件** → 主题、尺寸、`soft`/`outline`/`ghost` 变体与全包按钮 100% 同源。
- 非 GET 动作输出 `data-xf-row-action` / `data-url` / `data-method` / `data-confirm`，
  由 `RowActions`（xfadmin.js）统一接管「确认 → AJAX → toast → 重载表格」。
- `authorize()` / `visible()` 不通过时返回空串（`Action::shouldRender()`），
  因此把权限判定写进动作定义即可，模板层无需再包 `@can`。
- `ActionBar` 支持 `Action` 实例与数组配置、组件实例、HTML 混排：

```php
echo XfAdmin::actionBar(['align' => 'between', 'items' => [
    Action::make('导出')->icon('ti ti-download')->url('/export'),
    ['text' => '新建', 'variant' => 'primary', 'href' => '/create'],   // 数组写法
]]);
```

---

## 五、表单校验链路

字段组件的校验状态按三级回退，**服务端校验结果自动联通到 UI**，无需逐字段手工接线：

```php
// ① 显式错误文案（最高优先，适合局部 AJAX 回填）
echo XfAdmin::input(['name' => 'email', 'label' => '邮箱'])->error('邮箱格式不正确');

// ② 宿主框架解析器（Laravel 下 Provider 已自动接入 session('errors')）
echo XfAdmin::input(['name' => 'email', 'label' => '邮箱']);   // 自动 is-invalid + 错误文案

// ③ 显式通过（覆盖历史错误，用于「已修正」的分区重渲染）
echo XfAdmin::input(['name' => 'email', 'state' => 'valid']);
```

输出的联动包括：`is-invalid`（控件着色）、`aria-invalid="true"`、
`aria-describedby`（指向错误节点）、`.invalid-feedback d-block`（服务端错误立即可见）。

---

## 六、CSP nonce

```php
// 中间件生成 nonce 后
XfAdmin::setCspNonce($nonce);
```

`head()` / `scripts()` 输出的每个 `<script>` / `<style>`（含组件内联初始化代码）都会携带 `nonce`。
非法字符（引号、空格等）一律忽略，防止属性注入；未设置时输出与未启用 CSP **完全一致**。

---

## 七、组合示例：一个完整的管理页

```php
echo XfAdmin::page([
    'title' => '用户管理',
    'content' => XfAdmin::stack([
        XfAdmin::statRow(['items' => [
            ['title' => '总用户', 'value' => 1024, 'icon' => 'ti ti-users', 'variant' => 'primary'],
        ]]),
        XfAdmin::card([
            'title' => '用户列表',
            'tools' => [XfAdmin::actionBar(['items' => [
                Action::make('新增')->icon('ti ti-plus')->url('/users/create'),
            ]])],
            'body' => XfAdmin::dataTable([
                'id' => 'user-table',
                'data' => $rows,
                'columns' => [
                    TextColumn::make('name')->label('姓名')->sortable(),
                    BadgeColumn::make('status')->label('状态')->colors(['1' => 'success', '0' => 'danger']),
                    ActionColumn::make('op')->label('操作')->actions([...]),
                ],
            ]),
        ]),
    ])->gap('gap-4'),
]);
```

所有层级（页面 → 容器 → 卡片 → 表格 → 列 → 动作）都可独立替换、单独复用，
且因为样式同源（Button / Table / Card 均为唯一实现），不会出现「两个按钮风格不一致」这类冲突。
