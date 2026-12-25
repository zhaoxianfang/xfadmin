<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Layout;

use zxf\XfAdmin\Components\Component;

/**
 * 可拖动分栏布局（左右两栏，原生 JS，无外部依赖）
 *
 * 常用于「目录树 + 内容区」「列表 + 详情」这类后台经典两栏布局。
 * 拖动中间分隔条可调整宽度，双击分隔条恢复初始比例，结果存入 localStorage。
 *
 * XfAdmin::splitPane([
 *     'left'  => XfAdmin::card([...]),   // 左栏内容（HTML 或组件）
 *     'right' => XfAdmin::card([...]),   // 右栏内容（HTML 或组件）
 *     'ratio' => 30,                     // 左栏初始占比（百分比，10~90）
 *     'min'   => 20,                     // 左栏最小占比（百分比）
 *     'height' => '600px',               // 容器高度（留空则自适应内容）
 *     'storage_key' => 'xf-split-demo',  // 记忆宽度的 localStorage 键（留空则不记忆）
 * ])
 */
class SplitPane extends Component
{
    protected function defaults(): array
    {
        return [
            'left' => '',
            'right' => '',
            'ratio' => 30,
            'min' => 20,
            'height' => '600px',
            'storage_key' => null,
        ];
    }

    protected function html(): string
    {
        $ratio = max(10, min(90, $this->intOpt('ratio', 30)));
        $min = max(10, min(45, $this->intOpt('min', 20)));
        $height = $this->cssLen($this->get('height'), '');
        $style = $height !== '' ? 'height:'.$height.';' : '';
        $storageKey = $this->stringOpt('storage_key');

        return '<div'.$this->attrs(array_merge([
            'class' => 'xf-split-pane d-flex',
            'style' => $style,
        ], $this->initAttrs('splitPane', [
            'ratio' => $ratio,
            'min' => $min,
            'storage_key' => $storageKey !== '' ? $storageKey : null,
        ]))).'>'
            .'<div class="xf-split-left" style="flex:0 0 '.$ratio.'%;">'.$this->raw($this->get('left')).'</div>'
            .'<div class="xf-split-gutter" role="separator" aria-orientation="vertical" tabindex="0"'
            .' aria-label="拖动调整左右栏宽度" title="拖动调整，双击复位"></div>'
            .'<div class="xf-split-right flex-grow-1">'.$this->raw($this->get('right')).'</div>'
            .'</div>';
    }
}
