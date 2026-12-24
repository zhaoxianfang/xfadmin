<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Concerns;

use Closure;
use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 子组件集合（Schema）能力
 *
 * 让任意容器组件具备「最小化拆分 + 最大化组装」能力，对标 Filament 的
 * schema() 容器语义，但完全兼容本包的「数组配置 + 链式属性」双写法：
 *
 *  - schema([...])      批量设置子组件（数组 / 单个组件 / 闭包 / HTML 字符串）
 *  - add($child)        追加一个子组件（多次调用按顺序累积）
 *  - prepend($child)    前插一个子组件
 *  - slot($name,$c)     具名插槽（header/footer/actions 等），供组件按名取用
 *  - hasSlot/getSlot    查询插槽
 *  - children()         取当前子组件集合（用于外部检查与测试）
 *  - renderSchema()     统一渲染（递归解析闭包 / 组件 / 数组 / 字符串）
 *
 * 子组件解析规则（与 Component::raw() 一致，保证与全包链路兼容）：
 *  - Component / Stringable / 可字符串化对象 → 直接输出
 *  - Closure → 以容器自身为入参调用后递归解析（惰性内容）
 *  - 数组 → ['component' => 别名, 'options' => [...]] 走组件工厂；其余按列表递归
 *  - 标量 / 字符串 → 原样输出（视为可信 HTML，与 fields 槽位语义一致）
 *
 * 使用方约定：trait 只负责「收集 + 解析 + 统一包裹」，不改变组件自身的
 * defaults()/html() 语义；组件按需在 html() 中调用 renderSchema()。
 */
trait HasSchema
{
    /** @var array<int,mixed> 已收集的子组件（按顺序） */
    protected array $schemaChildren = [];

    /** @var array<string,mixed> 具名插槽 */
    protected array $schemaSlots = [];

    /**
     * 批量设置子组件（可多次调用，按调用顺序累积）
     *
     * @param  mixed  $schema  子组件集合：数组 / 单个组件 / 闭包 / HTML 字符串
     * @param  string|null  $slot  指定具名插槽（null 表示追加到主集合）
     */
    public function schema(mixed $schema = null, ?string $slot = null): static
    {
        if ($schema === null) {
            return $this;
        }
        // 单个组件 / 闭包 / 标量：视为一个子组件；数组才按列表展开
        if (! is_array($schema)) {
            return $this->add($schema, $slot);
        }
        foreach ($schema as $child) {
            $this->add($child, $slot);
        }

        return $this;
    }

    /**
     * 追加一个子组件
     *
     * @param  mixed  $child  子组件（组件实例 / 闭包 / 数组 / HTML 字符串 / 数组配置）
     * @param  string|null  $slot  指定具名插槽
     */
    public function add(mixed $child, ?string $slot = null): static
    {
        if ($child === null || $child === '') {
            return $this;
        }
        $slot = $slot === null ? '' : trim($slot);
        if ($slot !== '') {
            return $this->slot($slot, $child);
        }
        $this->schemaChildren[] = $child;

        return $this;
    }

    /** 前插一个子组件（用于「默认内容在前、自定义内容在后」的反向场景） */
    public function prepend(mixed $child): static
    {
        if ($child === null || $child === '') {
            return $this;
        }
        array_unshift($this->schemaChildren, $child);

        return $this;
    }

    /** 设置具名插槽内容（同名插槽按「追加」语义累积） */
    public function slot(string $name, mixed $content): static
    {
        $name = trim($name);
        if ($name === '') {
            return $this;
        }
        if (array_key_exists($name, $this->schemaSlots)) {
            $this->schemaSlots[$name] = [$this->schemaSlots[$name], $content];
        } else {
            $this->schemaSlots[$name] = $content;
        }

        return $this;
    }

    /** 是否存在指定插槽（内容为 null/'' 视为不存在） */
    public function hasSlot(string $name): bool
    {
        return isset($this->schemaSlots[$name]) && $this->schemaSlots[$name] !== '' && $this->schemaSlots[$name] !== [];
    }

    /** 读取插槽原始内容（未设置返回 null） */
    public function getSlot(string $name): mixed
    {
        return $this->schemaSlots[$name] ?? null;
    }

    /** 渲染具名插槽（未设置返回空串） */
    protected function renderSlot(string $name): string
    {
        return $this->hasSlot($name) ? $this->resolveSchemaChild($this->schemaSlots[$name]) : '';
    }

    /** 当前子组件集合（外部检查 / 测试用） */
    public function children(): array
    {
        return $this->schemaChildren;
    }

    /** 是否已收集子组件 */
    public function hasSchema(): bool
    {
        return $this->schemaChildren !== [];
    }

    /**
     * 统一渲染子组件集合
     *
     * @param  mixed  $children  子组件集合（null 表示使用内部已收集的 children()）
     * @param  array  $options  渲染选项：
     *                           - wrapper    bool    是否包裹容器（默认 true）
     *                           - direction  string  column|row（默认 column）
     *                           - gap        string  Bootstrap gap 工具类或 none（默认 gap-3）
     *                           - class      string  追加到容器的 class
     *                           - tag        string  容器标签（默认 div）
     * @return string 渲染后的 HTML（空集合返回空串，不产出空容器）
     */
    protected function renderSchema(mixed $children = null, array $options = []): string
    {
        $children = $children === null ? $this->schemaChildren : $children;
        if (! is_array($children)) {
            $children = [$children];
        }
        if ($children === []) {
            return '';
        }

        $direction = ($options['direction'] ?? 'column') === 'row' ? 'row' : 'column';
        $gap = $this->schemaGap((string) ($options['gap'] ?? 'gap-3'));
        $tag = $this->enum($options['tag'] ?? 'div', ['div', 'section', 'article', 'main', 'aside'], 'div');

        $html = '';
        foreach ($children as $child) {
            $html .= $this->resolveSchemaChild($child);
        }
        if ($html === '') {
            return '';
        }
        if (($options['wrapper'] ?? true) === false) {
            return $html;
        }
        $class = Html::cls('xf-schema', $direction === 'row' ? 'd-flex flex-row' : 'd-flex flex-column', $gap, $options['class'] ?? null);

        return '<'.$tag.' class="'.$this->escape($class).'">'.$html.'</'.$tag.'>';
    }

    /**
     * 递归解析单个子组件
     *
     * @param  mixed  $child  子组件
     * @return string 渲染结果
     */
    protected function resolveSchemaChild(mixed $child): string
    {
        if ($child === null || $child === '' || $child === []) {
            return '';
        }
        if ($child instanceof Closure) {
            return $this->resolveSchemaChild($child($this));
        }
        // 组件 / 可字符串化对象：复用 render()（含条件渲染与栅格包裹）
        if ($child instanceof Component || $child instanceof \Stringable) {
            return (string) $child;
        }
        if (is_array($child)) {
            // 组件工厂写法：['component' => 'card', 'options' => [...]]
            if (isset($child['component']) && is_string($child['component'])) {
                return (string) \zxf\XfAdmin\XfAdmin::component($child['component'], (array) ($child['options'] ?? []));
            }
            // 其余数组：按列表递归（保证嵌套任意深度都可解析）
            $html = '';
            foreach ($child as $nested) {
                $html .= $this->resolveSchemaChild($nested);
            }

            return $html;
        }

        return $this->raw($child);
    }

    /** gap 归一化：仅放行 Bootstrap gap 工具类，非法值回退 gap-3（避免 class 逃逸） */
    protected function schemaGap(string $gap): string
    {
        $gap = trim($gap);
        if ($gap === '' || $gap === 'none' || $gap === '0') {
            return '';
        }
        if (preg_match('/^(?:gap|gx|gy)-(?:0|1|2|3|4|5)$/', $gap) === 1) {
            return $gap;
        }

        return 'gap-3';
    }
}
