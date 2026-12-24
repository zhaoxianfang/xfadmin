<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table;

use BadMethodCallException;
use Closure;
use zxf\XfAdmin\Support\Html;

/**
 * 表格列抽象（Fluent Column）
 *
 * 目标：把「列定义」从散落的数组键收敛为可链式、可复用、可单测的对象，
 * 同时保持对既有数组写法的 100% 兼容（Column 最终仍产出数组配置，
 * 由 Table::columns() 统一归一化，不改变任何既有渲染路径）。
 *
 * 用法：
 *   XfAdmin::table(['data' => $rows, 'columns' => [
 *       TextColumn::make('name')->label('姓名')->sortable()->alignCenter(),
 *       BadgeColumn::make('status')->label('状态')->colors(['1' => 'success', '0' => 'danger']),
 *       MoneyColumn::make('total')->label('金额'),
 *       ActionColumn::make('op')->label('操作')->actions([...]),
 *       'created_at' => ['label' => '创建时间', 'format' => fn ($v) => $v],  // 旧写法继续可用
 *   ]])
 *
 * 与 DataTable 的关系：DataTable extends Table，同样复用本归一化结果，
 * 因此同一份列定义可同时服务静态表格与服务端表格，无需两套写法。
 */
abstract class Column
{
    /** 数据字段名（对应行数组键 / 对象属性） */
    protected string $name;

    /** 列配置（键与 defaults() 一致） */
    protected array $options = [];

    /**
     * 构造
     *
     * @param  mixed  $name  字段名（误传数组/对象等非标量值时回退空串，避免 TypeError）
     * @param  array  $options  列配置
     */
    public function __construct(mixed $name = '', array $options = [])
    {
        $this->name = is_scalar($name) ? (string) $name : '';
        $this->options = array_replace_recursive($this->defaults(), $options);
    }

    /** 工厂：TextColumn::make('name') */
    public static function make(mixed $name = '', array $options = []): static
    {
        return new static($name, $options);
    }

    /** 列默认配置（子类可扩展） */
    protected function defaults(): array
    {
        return [
            'label' => null,        // 表头文案；null 时回退字段名
            'align' => null,        // start | center | end（同时作用于表头与单元格）
            'width' => null,        // 列宽（px/%/rem，经 Table 的 cssLen 白名单校验）
            'class' => null,        // 追加到 <th> 的 class
            'cell_class' => null,   // 追加到 <td> 的 class
            'sortable' => null,     // 是否可排序（null = 交由表格默认）
            'searchable' => null,   // 是否可搜索（null = 交由表格默认）
            'search_operate' => null,   // 搜索运算符：like|=|!=|>|>=|<|<=|between|in|null|notnull
            'search_type' => null,      // 搜索控件：text|select|number|date|daterange|datetime
            'default_sort' => null,     // 默认排序方向：asc|desc（null = 不参与默认排序）
            'visible' => null,      // 是否可见（null = 可见）
            'format' => null,       // Closure(mixed $value, mixed $row): mixed 服务端格式化
            'cell' => null,         // 单元格渲染器：Component|Stringable|Closure(mixed $value, mixed $row)|HTML 串（优先于 format）
            'raw' => false,         // format/cell 返回值是否按 HTML 输出
            'render' => null,       // DataTable 前端渲染器名或配置
            'template' => null,     // DataTable {field} 模板
            'badges' => null,       // 值 => Bootstrap 颜色 映射
            'empty' => null,        // 空值占位（默认由表格统一处理）
        ];
    }

    /**
     * 链式设置（未定义方法即视为列配置键，等价 ->set(key, value)）
     *
     * @param  string  $method  方法名（即配置键）
     * @param  array  $arguments  参数：无参为读取，首个参数为写入
     * @return mixed 读取返回配置值，写入返回 $this
     *
     * @throws BadMethodCallException 配置键不存在时抛出（拼写错误立即暴露，不静默失效）
     */
    public function __call(string $method, array $arguments): mixed
    {
        // 配置键归一：同时支持蛇形键（name_field）与驼峰链式写法（nameField），
        // 使 ->nameField('x') 与 ->name_field('x') 等价（对标 Filament 的驼峰链式习惯）
        $key = array_key_exists($method, $this->options) ? $method : $this->snakeKey($method);
        if ($key === null) {
            throw new BadMethodCallException(sprintf(
                'XfAdmin 列 %s 不存在配置键 [%s]，可用键：%s',
                static::class,
                $method,
                implode(', ', array_keys($this->options))
            ));
        }
        if ($arguments === []) {
            // 布尔型配置键：无参调用即「启用」（->external() 等价 ->external(true)），
            // 这是链式标志方法的标准语义；读取当前值请用 getOption()/get()。
            if (is_bool($this->options[$key])) {
                $this->options[$key] = true;

                return $this;
            }

            return $this->options[$key];
        }
        $this->options[$key] = $arguments[0];

        return $this;
    }

    /**
     * 驼峰方法名 → 蛇形配置键（无对应键时返回 null）
     *
     * @param  string  $method  方法名
     * @return string|null 匹配到的配置键
     */
    protected function snakeKey(string $method): ?string
    {
        // 仅在小写字母/数字后出现的首个大写字母前插入下划线，避免 URL 这类全大写缩写被拆成 u_r_l
        $snake = strtolower((string) preg_replace('/(?<=[a-z0-9])([A-Z])/', '_$1', $method));

        return array_key_exists($snake, $this->options) ? $snake : null;
    }

    /**
     * 对齐（同时作用于表头与单元格，保证表头文字与内容对齐统一）
     *
     * @param  string  $align  start | center | end
     */
    public function align(string $align): static
    {
        $this->options['align'] = in_array($align, ['start', 'center', 'end'], true) ? $align : null;

        return $this;
    }

    /** 居中对齐（快捷方法） */
    public function alignCenter(): static
    {
        return $this->align('center');
    }

    /** 右对齐（快捷方法，数值列惯用） */
    public function alignEnd(): static
    {
        return $this->align('end');
    }

    /** 可排序（不带参数 = true） */
    public function sortable(bool $sortable = true): static
    {
        $this->options['sortable'] = $sortable;

        return $this;
    }

    /** 可搜索（不带参数 = true） */
    public function searchable(bool $searchable = true): static
    {
        $this->options['searchable'] = $searchable;

        return $this;
    }

    /** 不可排序（链式快捷方法） */
    public function noSort(): static
    {
        $this->options['sortable'] = false;

        return $this;
    }

    /** 不可搜索（链式快捷方法） */
    public function noSearch(): static
    {
        $this->options['searchable'] = false;

        return $this;
    }

    /**
     * 搜索运算符（决定服务端如何比较该列的搜索值，参照 FastAdmin 的 op 语义）
     *
     * @param  string  $operate  like|=|!=|>|>=|<|<=|between|in|null|notnull
     */
    public function searchOperate(string $operate): static
    {
        $allowed = ['like', '=', '!=', '>', '>=', '<', '<=', 'between', 'in', 'null', 'notnull'];
        $normalized = strtolower(trim($operate));
        $this->options['search_operate'] = in_array($normalized, $allowed, true) ? $normalized : 'like';

        return $this;
    }

    /**
     * 搜索控件类型（决定搜索面板中该列渲染什么控件）
     *
     * @param  string  $type  text|select|number|date|daterange|datetime
     */
    public function searchType(string $type): static
    {
        $allowed = ['text', 'select', 'number', 'date', 'daterange', 'datetime'];
        $this->options['search_type'] = in_array($type, $allowed, true) ? $type : 'text';

        return $this;
    }

    /**
     * 默认排序（表格未显式指定 order 时，按本列方向排序）
     *
     * @param  string  $dir  asc|desc
     */
    public function defaultSort(string $dir = 'asc'): static
    {
        $this->options['default_sort'] = strtolower($dir) === 'desc' ? 'desc' : 'asc';

        return $this;
    }

    /** 可见性（false 时不输出该列） */
    public function visible(bool $visible = true): static
    {
        $this->options['visible'] = $visible;

        return $this;
    }

    /**
     * 服务端格式化（闭包入参统一为 (值, 整行)，同时支持只接收值的单参闭包）
     *
     * @param  Closure  $formatter  格式化闭包
     * @param  bool  $raw  返回值是否按 HTML 输出（默认 true：格式化结果通常已是 HTML 片段）
     */
    public function format(Closure $formatter, bool $raw = true): static
    {
        $this->options['format'] = $formatter;
        $this->options['raw'] = $raw;

        return $this;
    }

    /**
     * 从整行数据中取出字段值（数组用点号路径，对象读属性）
     *
     * 统一取值入口：Column 的 cell/format 包装、Table 的默认渲染都走这里，
     * 保证「对象行 / 数组行 / 嵌套键」三种数据形态取值语义完全一致。
     *
     * @param  mixed  $row  整行数据
     * @param  string  $field  字段名（支持 a.b 嵌套）
     * @return mixed 字段值；行形态不支持时返回 null
     */
    public static function valueOf(mixed $row, string $field): mixed
    {
        if (is_array($row)) {
            return Html::get($row, $field);
        }
        if (is_object($row)) {
            return $row->{$field} ?? null;
        }

        return null;
    }

    /** 数据字段名 */
    public function getName(): string
    {
        return $this->name;
    }

    /** 读取配置（内部/测试用） */
    public function getOption(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->options) ? $this->options[$key] : $default;
    }

    /**
     * 输出与 Table/DataTable 兼容的数组列配置
     *
     * 产出键：key/label/class/cell_class/width/sortable/searchable/visible
     *        format/raw（服务端格式化）/render/template/badges（前端渲染）
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        $options = $this->options;
        $align = is_string($options['align']) && in_array($options['align'], ['start', 'center', 'end'], true)
            ? 'text-'.$options['align']
            : null;

        $config = [
            'key' => $this->name,
            'label' => $options['label'] ?? $this->name,
            'class' => Html::cls($options['class'] ?? null, $align),
            'cell_class' => Html::cls($options['cell_class'] ?? null, $align),
        ];
        if ($options['width'] !== null && $options['width'] !== '') {
            $config['width'] = $options['width'];
        }
        foreach (['sortable', 'searchable', 'visible'] as $flagKey) {
            if ($options[$flagKey] !== null) {
                $config[$flagKey] = (bool) $options[$flagKey];
            }
        }
        // 搜索运算符 / 控件类型 / 默认排序：仅在显式声明时输出，
        // 保证「未声明」的列完全不受影响（与既有数组列定义 100% 兼容）
        if (is_string($options['search_operate']) && $options['search_operate'] !== '') {
            $config['search_operate'] = $options['search_operate'];
        }
        if (is_string($options['search_type']) && $options['search_type'] !== '') {
            $config['search_type'] = $options['search_type'];
        }
        if (is_string($options['default_sort']) && $options['default_sort'] !== '') {
            $config['default_sort'] = $options['default_sort'];
        }
        if ($options['render'] !== null) {
            $config['render'] = $options['render'];
        }
        if ($options['template'] !== null) {
            $config['template'] = $options['template'];
        }
        if (is_array($options['badges'])) {
            $config['badges'] = $options['badges'];
        }
        // 服务端格式化：包一层适配闭包，把「整行」入参转换为 (值, 整行) 双参
        $formatter = $options['format'];
        if ($formatter instanceof Closure) {
            $field = $this->name;
            $config['format'] = static function (mixed $row) use ($formatter, $field): mixed {
                if (is_array($row)) {
                    $value = Html::get($row, $field);
                } elseif (is_object($row)) {
                    $value = $row->{$field} ?? null;
                } else {
                    $value = null;
                }

                return $formatter($value, $row);
            };
            $config['raw'] = (bool) $options['raw'];
        }
        // 单元格渲染器：闭包统一适配为 (值, 整行) 双参，静态组件/HTML 原样透传。
        // 优先级高于 format —— cell 专用于「整格自定义内容」（如表单控件），
        // format 专用于「值格式化」，两者职责分离，混用时 cell 生效。
        $renderer = $options['cell'];
        if ($renderer instanceof Closure) {
            $field = $this->name;
            $config['cell'] = static fn (mixed $row): mixed => $renderer(self::valueOf($row, $field), $row);
        } elseif ($renderer !== null) {
            $config['cell'] = $renderer;
        }
        $config['empty'] ??= $options['empty'];

        return $config;
    }
}
