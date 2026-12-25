<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 前后对比滑块（左右拖动分界线，对比「处理前 / 处理后」两张图）
 *
 * 常用于老照片修复、去水印、滤镜预览、设计稿比对等场景。
 *
 * XfAdmin::compareSlider([
 *     'before' => '/storage/old.jpg',    // 左侧（处理前）图片
 *     'after'  => '/storage/new.jpg',    // 右侧（处理后）图片
 *     'start'  => 50,                    // 分界线初始位置（百分比 0~100）
 *     'before_label' => '处理前',
 *     'after_label'  => '处理后',
 *     'ratio'  => '16/9',                // 容器宽高比（也可传 '4/3'、'1'）
 *     // 也可直接传子节点内容（如 img 组件），优先级高于 before/after 路径
 *     'before_content' => null,
 *     'after_content'  => null,
 * ])
 *
 * 无障碍：分界线本质是一个 range 滑块，故底层用原生 <input type="range">，
 * 键盘左右方向键即可调整，读屏会把它读成「滑块」而不是「一张图」。
 */
class CompareSlider extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'before' => '',
            'after' => '',
            'before_content' => null,
            'after_content' => null,
            'before_label' => '处理前',
            'after_label' => '处理后',
            'start' => 50,
            'ratio' => '16/9',
            'label' => '前后对比',   // 滑块的无障碍名称
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $beforeContent = $this->get('before_content');
        $afterContent = $this->get('after_content');

        // 内容槽位的渲染语义：组件 / 闭包 / 数组照常原样渲染，纯字符串一律转义。
        // 与 raw() 的区别见 Component::text()：避免调用方传一个来路不明的字符串就被当 HTML 执行。
        $beforeHtml = $beforeContent !== null
            ? $this->text($beforeContent)
            : $this->imageTag($this->get('before'), $this->stringOpt('before_label', '处理前'));
        $afterHtml = $afterContent !== null
            ? $this->text($afterContent)
            : $this->imageTag($this->get('after'), $this->stringOpt('after_label', '处理后'));

        // 两张图都为空时直接不渲染，避免输出一个空框
        if (trim($beforeHtml) === '' && trim($afterHtml) === '') {
            return '';
        }

        $ratio = $this->cssRatio($this->get('ratio'), '16/9');
        $start = max(0, min(100, $this->intOpt('start', 50)));

        $html = '<div'.$this->attrs([
            'class' => 'xf-compare',
            'style' => 'aspect-ratio:'.$ratio,
            // 初始化器只做一件事：把 range 的当前值同步到 --xf-compare-pos
            ...$this->initAttrs('compare', ['start' => $start]),
        ]).'>';

        // 底层：处理前（完整铺满容器）
        $html .= '<div class="xf-compare-pane is-before">'.$beforeHtml.'</div>';

        // 顶层：处理后（用 clip-path 裁切，图片尺寸不变形，也不需要算宽度）
        $html .= '<div class="xf-compare-pane is-after" data-xf-compare-after>'.$afterHtml.'</div>';

        // 分界线 + 拖动手柄（位置由 CSS 变量驱动，切换时只改变量不重排 DOM）
        $html .= '<div class="xf-compare-divider" aria-hidden="true">'
            .'<span class="xf-compare-handle"><i class="ti ti-arrows-horizontal"></i></span></div>';

        // 原生 range：视觉上透明铺满容器，键盘与读屏都靠它
        $html .= '<input type="range" class="xf-compare-range" min="0" max="100" step="1"'
            .' value="'.$start.'" data-xf-compare-range'
            .' aria-label="'.$this->escape($this->stringOpt('label', '前后对比')).'"'
            .' aria-valuetext="'.$start.'%">';

        return $html.'</div>';
    }

    /**
     * 生成单张图片（含角标文案）
     *
     * @param  mixed  $src  图片地址
     * @param  string  $label  角标文字
     * @return string HTML；地址为空返回空串
     */
    private function imageTag(mixed $src, string $label): string
    {
        $url = $this->safeUrl($src, '');
        if ($url === '') {
            return '';
        }

        $html = '<img class="xf-compare-img" src="'.$this->escape($url).'" alt="'
            .$this->escape($label).'" loading="lazy" draggable="false">';
        if ($label !== '') {
            $html .= '<span class="xf-compare-badge">'.$this->escape($label).'</span>';
        }

        return $html;
    }
}
