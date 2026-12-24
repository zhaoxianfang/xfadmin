<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Concerns\HasSchema;
use zxf\XfAdmin\Support\Html;

/**
 * 组合容器（Stack）
 *
 * 全包唯一的「纯布局容器」，用于把任意组件按纵向/横向堆叠，
 * 解决业务页面里到处手写 `<div class="d-flex flex-column gap-3">` 的问题，
 * 也是「最小化拆分 + 最大化组装」的落地入口：
 *
 *   XfAdmin::stack([
 *       XfAdmin::card(['title' => 'A', 'body' => 'a']),
 *       XfAdmin::alert(['text' => 'b', 'variant' => 'warning']),
 *   ])->gap('gap-4');
 *
 *   XfAdmin::stack()
 *       ->direction('row')->gap('gap-2')->align('between')
 *       ->add(XfAdmin::button(['text' => '保存']))
 *       ->add(XfAdmin::button(['text' => '取消', 'variant' => 'light', 'soft' => true]));
 *
 *   // group 为同一容器的别名（语义上更贴近「成组排列」的场景）
 *   XfAdmin::group([
 *       XfAdmin::button(['text' => '上一步', 'variant' => 'light']),
 *       XfAdmin::button(['text' => '下一步']),
 *   ])->direction('row')->gap('gap-2');
 *
 * 子组件支持：组件实例 / 闭包 / ['component' => 别名, 'options' => [...]] / HTML 字符串，
 * 解析规则见 Concerns\HasSchema，与 Form 的 fields 槽位语义完全一致。
 */
class Stack extends Component
{
    use HasSchema;

    protected function defaults(): array
    {
        return [
            'direction' => 'column',  // column | row
            'gap' => 'gap-3',     // Bootstrap gap 工具类：gap-0..gap-5（传 none/'' 表示不设间距）
            'align' => null,       // start | center | end | between | around（横向分布）
            'wrap' => false,      // 横向时是否换行
            'tag' => 'div',      // div | section | article | main | aside
            'children' => [],       // 子组件（等价 ->schema()，便于数组一次性传入）
            'class' => null,
        ];
    }

    /** 方向：纵向（默认）/ 横向 */
    public function direction(string $direction): static
    {
        $this->options['direction'] = $direction === 'row' ? 'row' : 'column';

        return $this;
    }

    /** 间距（gap-0..gap-5 或 none） */
    public function gap(string $gap): static
    {
        $this->options['gap'] = $gap;

        return $this;
    }

    /**
     * 横向对齐/分布（仅在 direction=row 时生效）
     *
     * @param  string  $align  start|center|end|between|around
     */
    public function align(string $align): static
    {
        $this->options['align'] = $align;

        return $this;
    }

    protected function html(): string
    {
        $direction = $this->options['direction'] === 'row' ? 'row' : 'column';
        $alignMap = [
            'start' => 'justify-content-start',
            'center' => 'justify-content-center',
            'end' => 'justify-content-end',
            'between' => 'justify-content-between',
            'around' => 'justify-content-around',
        ];
        $align = $direction === 'row' ? ($alignMap[$this->scalarOpt('align')] ?? null) : null;

        // 子组件来源：构造函数 children + 数字键（XfAdmin::stack([$a, $b]) 的写法）+ ->schema()/->add() 累积
        $children = [];
        foreach ((array) $this->get('children', []) as $child) {
            $children[] = $child;
        }
        foreach ($this->options as $key => $value) {
            if (is_int($key) && $value !== null && $value !== '') {
                $children[] = $value;
            }
        }
        foreach ($this->children() as $child) {
            $children[] = $child;
        }
        if ($children === []) {
            return '';
        }

        $tag = $this->enum($this->options['tag'], ['div', 'section', 'article', 'main', 'aside'], 'div');
        $class = Html::cls(
            'xf-stack',
            $direction === 'row' ? 'd-flex flex-row' : 'd-flex flex-column',
            $align,
            (bool) $this->options['wrap'] ? 'flex-wrap' : '',
            // gap 误传数组/对象时 stringOpt 回退默认值，避免 "Array to string conversion" 告警
            $this->schemaGap($this->stringOpt('gap', 'gap-3')),
            $this->options['class'],
            $this->scalarOpt('class')
        );

        $inner = '';
        foreach ($children as $child) {
            $inner .= $this->resolveSchemaChild($child);
        }
        if ($inner === '') {
            return '';
        }

        return '<'.$tag.$this->attrs(['class' => $class]) .'>'.$inner.'</'.$tag.'>';
    }
}
