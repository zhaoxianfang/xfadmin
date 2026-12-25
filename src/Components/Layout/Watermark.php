<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Layout;

use zxf\XfAdmin\Components\Component;

/**
 * 水印容器（在任意内容上平铺半透明文字水印，用于「内部资料 / 禁止外传」等场景）
 *
 * 实现方式：把水印文字渲染成一张 SVG 磁贴（data URI），用 background-repeat 平铺，
 * 覆盖层 pointer-events:none 不拦截点击，内容层照常交互。
 *
 * XfAdmin::watermark([
 *     'text'    => '内部资料 请勿外传',   // 水印文字（多行用 items 传数组）
 *     'items'   => null,                 // ['第一行', '第二行']，与 text 互斥，优先使用
 *     'opacity' => 0.12,                 // 整体透明度
 *     'rotate'  => -24,                  // 旋转角度（度）
 *     'gap'     => '180px',              // 平铺间距
 *     'color'   => 'rgba(108,117,125,.9)', // 文字颜色
 *     'font_size' => 16,                 // 字号（像素）
 *     'content' => '这里是页面内容',       // 被水印覆盖的内容（组件/HTML/字符串）
 * ])
 *
 * 注意：水印是「防君子不防小人」的视觉手段，前端水印可以被开发者工具删除，
 * 需要真正防泄露时应在服务端导出/截图上叠加水印。
 */
class Watermark extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'text' => '',
            'items' => null,
            'opacity' => 0.12,
            'rotate' => -24,
            'gap' => null,
            'color' => 'rgba(108,117,125,.9)',
            'font_size' => 16,
            'content' => null,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $lines = $this->lines();
        if ($lines === []) {
            return '';
        }

        $opacity = $this->floatOpt('opacity', 0.12);
        $opacity = max(0.0, min(1.0, $opacity));
        $rotate = (int) max(-90, min(90, $this->intOpt('rotate', -24)));
        $fontSize = max(8, min(72, $this->intOpt('font_size', 16)));
        $gap = $this->cssLen($this->get('gap'), '');
        $color = $this->cssColor($this->get('color'), 'rgba(108,117,125,.9)');

        $tile = $this->tileSvg($lines, $color, $fontSize, $rotate, $gap !== '' ? $gap : '180px');

        $html = '<div'.$this->attrs(['class' => 'xf-watermark']).'>';
        $html .= '<div class="xf-watermark-layer" aria-hidden="true"'
            .' style="background-image:url('.$this->escape($tile).');opacity:'.$this->num($opacity)
            .($gap !== '' ? ';background-size:'.$gap.' auto' : '').'"></div>';

        $content = $this->get('content');
        if ($content !== null) {
            $html .= '<div class="xf-watermark-content">'.$this->raw($content).'</div>';
        }

        return $html.'</div>';
    }

    /**
     * 归一化水印文字行
     *
     * @return array<int,string> 按行拆分的文本
     */
    private function lines(): array
    {
        $items = $this->get('items');
        if (is_array($items)) {
            $lines = [];
            foreach ($items as $item) {
                $text = $this->scalarText($item);
                if ($text !== '') {
                    $lines[] = $text;
                }
            }

            return array_slice($lines, 0, 4);
        }

        $text = $this->stringOpt('text');
        if ($text === '') {
            return [];
        }

        // 纯文本按换行拆行，最多 4 行（再多会挤成一片糊，失去水印可读性）
        return array_slice(preg_split('/\r\n|\r|\n/', $text) ?: [$text], 0, 4);
    }

    /**
     * 生成一张水印 SVG 磁贴（返回可直接放进 url() 的 data URI）
     *
     * @param  array<int,string>  $lines  文字行
     * @param  string  $color  文字颜色
     * @param  int  $fontSize  字号
     * @param  int  $rotate  旋转角度
     * @param  string  $gap  平铺间距（决定磁贴尺寸）
     * @return string data:image/svg+xml 地址
     */
    private function tileSvg(array $lines, string $color, int $fontSize, int $rotate, string $gap): string
    {
        // 磁贴尺寸取间距像素值（cssLen 已保证是「数字+单位」，此处只需数字部分）
        $size = (int) max(80, min(480, (float) preg_replace('/[^0-9.]/', '', $gap)));
        $lineHeight = $fontSize + 6;
        $totalHeight = $lineHeight * count($lines);
        $centerX = $size / 2;
        $centerY = $size / 2;
        $startY = $centerY - $totalHeight / 2 + $fontSize;

        $textNodes = '';
        foreach ($lines as $index => $line) {
            $textNodes .= '<text x="'.$this->num($centerX).'" y="'.$this->num($startY + $index * $lineHeight).'"'
                .' text-anchor="middle" font-size="'.$fontSize.'" fill="'.$this->svgSafe($color).'">'
                .$this->svgSafe($line).'</text>';
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$size.'" height="'.$size.'"'
            .' viewBox="0 0 '.$size.' '.$size.'">'
            .'<g transform="rotate('.$rotate.' '.$this->num($centerX).' '.$this->num($centerY).')"'
            .' font-family="system-ui,-apple-system,Segoe UI,Helvetica,Arial,sans-serif">'
            .$textNodes.'</g></svg>';

        // data URI 统一走 rawurlencode：既避免引号/尖括号打断 CSS url()，又不需要 base64
        return 'data:image/svg+xml,'.rawurlencode($svg);
    }

    /**
     * SVG 文本转义：除了 HTML 实体，还要处理 & 与引号（SVG 是 XML，非法字符会让整张贴图失效）
     *
     * @param  string  $value  原文
     * @return string 转义结果
     */
    private function svgSafe(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * 数字格式化：去掉多余小数位，保证 SVG/opacity 属性合法
     *
     * @param  float  $value  原始数值
     * @return string 格式化结果
     */
    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.') ?: '0';
    }
}
