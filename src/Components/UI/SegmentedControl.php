<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 分段控件（一组互斥的「按钮式」单选，用于视图切换 / 范围筛选 / 密度切换）
 *
 * 与 Radio 组件的区别：Radio 是标准表单控件（要提交、要 label 排版），
 * SegmentedControl 是「视觉控件」，把 radio 藏起来（Bootstrap `.btn-check`），
 * 只显示一排可点的按钮，选中项自动填充主题色。纯 CSS 实现，无需任何 JS。
 *
 * 如果需要「点了就切换下面某个面板的显示」，把 panels 设为 true：
 * 每个 item 的 target 写面板的 CSS 选择器，xfadmin.js 的 segmented 组件负责隐藏其余面板。
 *
 * XfAdmin::segmentedControl([
 *     'name'  => 'view',                 // radio 的 name（同页多组时必填，避免串组）
 *     'items' => [
 *         ['value' => 'list', 'label' => '列表', 'icon' => 'ti ti-list', 'target' => '#panel-list'],
 *         ['value' => 'grid', 'label' => '网格', 'icon' => 'ti ti-layout-grid', 'target' => '#panel-grid'],
 *     ],
 *     'value'     => 'list',             // 默认选中项（null = 选第一项）
 *     'size'      => 'sm',               // '' | 'sm' | 'lg'
 *     'variant'   => 'primary',          // 选中后的填充色
 *     'fill'      => true,               // 均分整行宽度（默认按内容宽度）
 *     'connected' => false,              // true = 按钮紧贴成一条（无间隙）
 *     'panels'    => true,               // true = 按 target 切换面板（自动挂载 JS 初始化器）
 *     'label'     => '视图切换',          // 无障碍分组名（aria-label）
 * ])
 */
class SegmentedControl extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'name' => 'segmented',
            'items' => [],
            'value' => null,        // 默认选中值；null 时选中第一项
            'size' => 'sm',
            'variant' => 'primary',
            'fill' => false,
            'connected' => false,
            'panels' => false,
            'scope' => null,        // panels 模式下的面板容器选择器（默认在整页内查找）
            'label' => null,        // aria-label
            'icon_only' => false,   // true = 只显示图标（label 进 aria-label / title）
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $items = $this->arrayOpt('items');
        if ($items === []) {
            return '';
        }

        $rootId = $this->resolveId('xf-segmented');
        $name = $this->stringOpt('name', 'segmented');
        $variant = $this->enum($this->get('variant'), self::ENUM_VARIANT, 'primary');
        // 尺寸白名单：'' 表示默认尺寸，不加 btn-sm / btn-lg
        $size = $this->get('size') === '' ? '' : $this->enum($this->get('size'), self::ENUM_SIZE, 'sm');
        $iconOnly = (bool) $this->get('icon_only');

        $class = Html::cls('xf-segmented', [
            'is-fill' => (bool) $this->get('fill'),
            'is-connected' => (bool) $this->get('connected'),
        ]);

        // panels 模式才挂 JS 初始化器，纯展示场景不加载任何脚本
        $extra = [];
        if ($this->get('panels')) {
            $extra = $this->initAttrs('segmented', [
                'scope' => $this->scalarOpt('scope'),
            ]);
        }

        $attrs = [
            'class' => $class,
            'role' => 'group',
            'aria-label' => $this->stringOpt('label', '分段切换'),
        ];

        $selected = $this->get('value');
        $checkedDone = false;
        $index = 0;

        $html = '<div'.$this->attrs($attrs + $extra === [] ? [] : $extra).'>';

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $value = $this->scalarText($item['value'] ?? $index);
            $label = $this->scalarText($item['label'] ?? $value);
            $icon = $this->iconClass($item['icon'] ?? '');
            $target = $this->scalarText($item['target'] ?? '');
            $disabled = (bool) ($item['disabled'] ?? false);

            $inputId = $rootId.'-'.($index + 1);
            // 选中判定：显式 value 命中则选中；未传 value 时默认选第一项（radio 组的常规语义）
            $isChecked = $selected === null ? $index === 0 : (string) $selected === $value;
            if ($isChecked) {
                $checkedDone = true;
            }

            $html .= '<input class="btn-check" type="radio" autocomplete="off"'
                .' name="'.$this->escape($name).'"'
                .' id="'.$this->escape($inputId).'"'
                .' value="'.$this->escape($value).'"'
                .($isChecked ? ' checked' : '')
                .($disabled ? ' disabled' : '')
                .($target !== '' ? ' data-xf-target="'.$this->escape($target).'"' : '')
                .'>';

            $btnClass = Html::cls('btn', 'btn-outline-'.$variant, $size !== '' ? 'btn-'.$size : '');
            $btnLabel = ($icon !== '' ? '<i class="'.$this->escape($icon).'"></i>' : '')
                .($iconOnly ? '' : ($icon !== '' ? ' ' : '').$this->escape($label));

            // icon_only 时按钮没有可见文字，把 label 补到 aria-label / title，读屏与悬浮提示都不丢信息
            $btnAttrs = $iconOnly
                ? ' aria-label="'.$this->escape($label).'" title="'.$this->escape($label).'"'
                : '';

            $html .= '<label class="'.$this->escape($btnClass).'" for="'.$this->escape($inputId).'"'.$btnAttrs.'>'
                .$btnLabel.'</label>';

            $index++;
        }

        // 所有 item 的 value 都与传入 value 不匹配：退化为选第一项，避免出现「无一选中」的空态
        if (! $checkedDone && $index > 0) {
            $html = preg_replace('/<input class="btn-check"/', '<input class="btn-check" checked', $html, 1) ?? $html;
        }

        return $html.'</div>';
    }
}
