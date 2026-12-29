<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 固定比例容器（图片/视频等比裁切，防止拉伸变形与列表卡片高低不齐）
 *
 * 纯 CSS 实现（aspect-ratio + object-fit），零 JS 依赖。
 * 解决常见排版问题：卡片列表里图片尺寸不一导致行高参差、头像或非方图被拉扁。
 *
 * XfAdmin::aspectRatioBox([
 *     'ratio' => '16/9',         // 1/1 | 4/3 | 16/9 | 3/4 | 3/2 | 自定义合法比例
 *     'fit' => 'cover',          // cover（裁切填满）| contain（完整显示）| fill（拉伸，一般不推荐）
 *     'width' => '320px',        // 容器宽度（留空则撑满父级）
 *     'rounded' => 'rounded-2',  // Bootstrap 圆角类
 *     'src' => '/images/a.jpg',  // 图片地址（也可留空，把任意 HTML 放进 content）
 *     'alt' => '示例图',          // 图片 alt
 *     'content' => null,         // 自定义内容（与 src 二选一）
 * ])
 */
class AspectRatioBox extends Component
{
    protected function defaults(): array
    {
        return [
            'ratio' => '16/9',
            'fit' => 'cover',
            'width' => null,
            'rounded' => 'rounded-2',
            'src' => null,
            'alt' => '',
            'content' => null,
        ];
    }

    protected function html(): string
    {
        $ratio = $this->scalarOpt('ratio', '16/9');
        // 只允许「数字/数字」比例，防止注入任意 CSS 声明
        if (preg_match('/^\s*\d+(?:\.\d+)?\s*\/\s*\d+(?:\.\d+)?\s*$/', $ratio) !== 1) {
            $ratio = '16/9';
        }
        $ratio = str_replace(' ', '', $ratio);
        $fit = $this->enum($this->get('fit'), ['cover', 'contain', 'fill', 'none', 'scale-down'], 'cover');
        $rounded = $this->enum($this->scalarOpt('rounded', 'rounded-2'), ['', 'rounded-0', 'rounded-1', 'rounded-2', 'rounded-3', 'rounded-circle', 'rounded-pill'], 'rounded-2');
        $width = $this->cssLen($this->get('width'), '');
        $style = 'aspect-ratio:'.$ratio.($width !== '' ? ';width:'.$width : '').';max-width:100%;';

        $src = $this->stringOpt('src');
        if ($src !== '') {
            // 图片尺寸由容器 aspect-ratio 与 object-fit 统一约束，避免非方图拉伸
            $inner = '<img src="'.$this->escape($this->img($src)).'" alt="'.$this->escape($this->stringOpt('alt')).'"'
                .' class="xf-ratio-box-media" style="object-fit:'.$fit.'">';
        } else {
            $inner = $this->raw($this->get('content'));
        }

        return '<div'.$this->attrs([
            'class' => Html::cls('xf-ratio-box overflow-hidden', $rounded),
            'style' => $style,
        ]).'>'.$inner.'</div>';
    }
}
