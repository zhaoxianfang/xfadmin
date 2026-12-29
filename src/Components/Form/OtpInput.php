<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Form;

use zxf\XfAdmin\Components\Component;

/**
 * 验证码 / 一次性密码输入（原生实现，无外部依赖）
 *
 * 支持自动跳格、退格回退、左右方向键切换、整串粘贴、隐藏字段同步提交；
 * 每次输入派发 `xf:otp-change`，填满时派发 `xf:otp-complete`
 * （detail: {value, complete, el}）。
 *
 * XfAdmin::otpInput([
 *     'length'   => 6,      // 位数（2~10）
 *     'name'     => 'otp',  // 隐藏字段名（留空则不输出）
 *     'value'    => '',     // 初始值
 *     'numeric'  => true,   // true=仅数字（inputmode=numeric），false=允许字符
 *     'mask'     => false,  // true=以密码形式隐藏每一位
 *     'gap'      => 3,      // 在第几位后显示分隔符（0=不分组）
 *     'disabled' => false,
 *     'hint'     => '请输入 6 位验证码',
 * ])
 */
class OtpInput extends Component
{
    protected function defaults(): array
    {
        return [
            'length' => 6,
            'name' => 'otp',
            'value' => '',
            'numeric' => true,
            'mask' => false,
            'gap' => 3,
            'disabled' => false,
            'hint' => '',
        ];
    }

    protected function html(): string
    {
        $length = max(2, min(10, $this->intOpt('length', 6)));
        $gap = max(0, min($length - 1, $this->intOpt('gap', 3)));
        $numeric = (bool) $this->get('numeric');
        $mask = (bool) $this->get('mask');
        $disabled = (bool) $this->get('disabled');
        $name = $this->stringOpt('name');
        $value = $this->scalarOpt('value');
        $hint = $this->scalarOpt('hint');

        $boxes = '';
        for ($i = 0; $i < $length; $i++) {
            if ($gap > 0 && $i === $gap) {
                $boxes .= '<span class="xf-otp-gap text-muted" aria-hidden="true">—</span>';
            }
            $char = $value !== '' && isset($value[$i]) ? $value[$i] : '';
            $boxes .= '<input'
                .' type="'.($mask ? 'password' : 'text').'"'
                .' inputmode="'.($numeric ? 'numeric' : 'text').'"'
                .' autocomplete="'.($i === 0 ? 'one-time-code' : 'off').'"'
                .' maxlength="1"'
                .' class="form-control form-control-lg text-center xf-otp-cell"'
                .' value="'.$this->escape($char).'"'
                .' aria-label="第 '.($i + 1).' 位验证码"'
                .' data-xf-otp-index="'.$i.'"'
                .($disabled ? ' disabled' : '')
                .'>';
        }

        $hidden = $name !== ''
            ? '<input type="hidden" name="'.$this->escape($name).'" value="'.$this->escape($value).'" data-xf-otp-hidden>'
            : '';

        return '<div'.$this->attrs(array_merge([
            'class' => 'xf-otp',
            'role' => 'group',
            'aria-label' => $hint !== '' ? $hint : '验证码输入',
        ], $this->initAttrs('otpInput', [
            'length' => $length,
            'numeric' => $numeric,
            'disabled' => $disabled,
        ]))).'>'
            .'<div class="xf-otp-boxes d-flex align-items-center gap-2 flex-wrap">'.$boxes.'</div>'
            .$hidden
            .($hint !== '' ? '<div class="form-text">'.$this->escape($hint).'</div>' : '')
            .'</div>';
    }
}
