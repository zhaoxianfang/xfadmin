<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Form;

use zxf\XfAdmin\Components\Component;

/**
 * 可交互星级评分输入（与纯展示型 `rating` 互补，原生实现无外部依赖）
 *
 * 支持点击选星、半星（allow_half）、键盘方向键 / Home / End 调节、隐藏字段随表单提交；
 * 每次变更派发 `xf:rating-change`（detail: {value, name, el}）。
 *
 * XfAdmin::ratingInput([
 *     'name'       => 'score',   // 隐藏字段名（留空则不输出）
 *     'value'      => 3.5,      // 初始分值
 *     'max'        => 5,        // 最高星数（1~10）
 *     'allow_half' => true,     // 是否允许半星
 *     'readonly'   => false,    // 只读模式
 *     'show_value' => true,     // 右侧显示当前分值
 *     'hint'       => '',       // 底部提示文本
 * ])
 */
class RatingInput extends Component
{
    protected function defaults(): array
    {
        return [
            'name' => 'score',
            'value' => 0,
            'max' => 5,
            'allow_half' => false,
            'readonly' => false,
            'show_value' => true,
            'hint' => '',
            'size' => null,
        ];
    }

    protected function html(): string
    {
        $max = max(1, min(10, $this->intOpt('max', 5)));
        $allowHalf = (bool) $this->get('allow_half');
        $readonly = (bool) $this->get('readonly');
        $name = $this->stringOpt('name');
        $value = max(0, min($max, (float) $this->scalarOpt('value')));
        $hint = $this->scalarOpt('hint');
        $size = $this->scalarOpt('size');

        $stars = '';
        for ($i = 1; $i <= $max; $i++) {
            $checked = $value >= $i ? 'full' : ($allowHalf && $value >= $i - 0.5 && $value < $i ? 'half' : 'empty');
            $stars .= '<button type="button" class="xf-rating-star"'
                .' role="radio" aria-checked="'.($checked === 'empty' ? 'false' : 'true').'"'
                .' aria-label="'.$i.' 星"'
                .' data-xf-rating-value="'.$i.'"'
                .' data-xf-rating-state="'.$checked.'"'
                .($readonly ? ' disabled' : '')
                .'><i class="ti '.($checked === 'full' ? 'ti-star-filled' : ($checked === 'half' ? 'ti-star-half-filled' : 'ti-star')).'"></i></button>';
        }

        $hidden = $name !== ''
            ? '<input type="hidden" name="'.$this->escape($name).'" value="'.$this->escape($value == (int) $value ? (int) $value : $value).'" data-xf-rating-hidden>'
            : '';

        return '<div'.$this->attrs(array_merge([
            'class' => 'xf-rating-input d-inline-flex align-items-center gap-2 flex-wrap'.($readonly ? ' is-readonly' : ''),
        ], $this->initAttrs('ratingInput', [
            'max' => $max,
            'allowHalf' => $allowHalf,
            'readonly' => $readonly,
            'name' => $name,
            'value' => $value,
        ]))).'>'
            .'<div class="xf-rating-stars d-inline-flex align-items-center" role="radiogroup"'
            .' aria-label="评分（共 '.$max.' 星）"'.($size !== '' ? ' style="font-size:'.$this->escape($size).'"' : '').'>'.$stars.'</div>'
            .($this->get('show_value') ? '<span class="xf-rating-value small fw-semibold">'.$this->escape($value == (int) $value ? (int) $value : $value).' / '.$max.'</span>' : '')
            .$hidden
            .($hint !== '' ? '<div class="form-text w-100">'.$this->escape($hint).'</div>' : '')
            .'</div>';
    }
}
