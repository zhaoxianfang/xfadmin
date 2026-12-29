<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 滚动进度条（原生 JS，无外部依赖）
 *
 * 固定在页面顶部，随滚动位置显示阅读进度；也支持监听某个内部滚动容器
 * （例如 SimpleBar 的 .simplebar-content-wrapper）。进度变化时派发
 * `xf:progress-change` 事件（detail: {percent}）。
 *
 * XfAdmin::scrollProgress([
 *     'height' => '3px',      // 进度条粗细
 *     'color' => 'primary',   // 语义色：primary|success|info|warning|danger|dark
 *     'container' => '',      // 滚动容器选择器；留空监听 window
 *     'reverse' => false,     // true = 反向（从 100% 递减到 0%）
 * ])
 */
class ScrollProgress extends Component
{
    protected function defaults(): array
    {
        return [
            'height' => '3px',
            'color' => 'primary',
            'container' => '',
            'reverse' => false,
        ];
    }

    protected function html(): string
    {
        $color = $this->enum($this->get('color'), ['primary', 'success', 'info', 'warning', 'danger', 'dark'], 'primary');
        $height = $this->cssLen($this->get('height'), '3px');
        if ($height === '') {
            $height = '3px';
        }

        return '<div'.$this->attrs(array_merge([
            'class' => 'xf-scroll-progress',
            'style' => 'height:'.$height,
            'role' => 'progressbar',
            'aria-label' => '页面阅读进度',
            'aria-valuemin' => '0',
            'aria-valuemax' => '100',
            'aria-valuenow' => '0',
        ], $this->initAttrs('scrollProgress', [
            'container' => $this->stringOpt('container'),
            'reverse' => (bool) $this->get('reverse'),
        ]))).'>'
            .'<div class="xf-scroll-progress-bar bg-'.$color.'" data-xf-progress-bar></div>'
            .'</div>';
    }
}
