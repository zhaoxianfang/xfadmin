<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Form;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Form\Concerns\FieldWrapper;
use zxf\XfAdmin\Support\Html;

/**
 * 下拉选择（原生 / Choices.js 增强 / Select2 增强，支持分组、多选、搜索、远程）
 *
 * XfAdmin::select([
 *     'name'    => 'city',
 *     'label'   => '城市',
 *     'options' => ['bj' => '北京', 'sh' => '上海'],                 // 或 [['value'=>,'label'=>,'disabled'=>]]
 *     'groups'  => ['直辖市' => ['bj' => '北京'], ...],              // 分组
 *     'value'   => 'bj',            // 多选传数组
 *     'multiple'=> false,
 *     'enhance' => 'choices',       // null | choices | select2
 *     'enhance_options' => [],      // 透传给增强插件
 * ])
 */
class Select extends Component
{
    use FieldWrapper;

    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return $this->fieldDefaults() + [
            'options' => [],
            'groups' => [],
            'multiple' => false,
            'size' => null,
            'enhance' => null,
            'enhance_options' => [],
        ];
    }

    /**
     * assets（protected实例方法）
     *
     * @return array result
     */
    protected function assets(): array
    {
        return match ($this->get('enhance')) {
            'choices' => ['choices'],
            'select2' => ['select2'],
            default => [],
        };
    }

    /**
     * render Options（protected实例方法）
     *
     * @param  array  $options  options
     * @return string result
     */
    protected function renderOptions(array $options): string
    {
        $selected = $this->arrayOpt('value');
        // 误传嵌套数组时 strval(array) 会触发 PHP 告警，统一经 scalarText 归一
        $selected = array_values(array_filter(
            array_map(fn ($item): string => $this->scalarText($item), $selected),
            static fn (string $item): bool => $item !== ''
        ));
        $html = '';

        foreach ($options as $value => $label) {
            if (is_array($label)) {
                $opt = $label;
                $value = $opt['value'] ?? $value;
                $label = $opt['label'] ?? $value;
            } else {
                $opt = [];
            }
            $html .= '<option'.Html::attrs([
                'value' => $value,
                'selected' => in_array((string) $value, $selected, true),
                'disabled' => (bool) ($opt['disabled'] ?? false),
            ]).'>'.$this->escape($label).'</option>';
        }

        return $html;
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $id = $this->resolveId('xf-select');
        // size 白名单兜底 ''（无尺寸类）：非法值不再回落成 lg，也不输出 "form-select-" 残类
        $size = $this->enum($this->get('size'), self::ENUM_SIZE, '');
        $sizeCls = $size !== '' ? 'form-select-'.$size : '';

        // name 误传数组时强转会触发 "Array to string conversion"，统一走 scalarOpt
        $name = $this->scalarOpt('name');
        $attrs = [
            'class' => Html::cls('form-select', $sizeCls, $this->controlStateClass()),
            'id' => $id,
            'name' => $name.($this->get('multiple') && $name !== '' && ! str_ends_with($name, '[]') ? '[]' : ''),
            'multiple' => (bool) $this->get('multiple'),
            'required' => (bool) $this->get('required'),
            'disabled' => (bool) $this->get('disabled'),
        ];

        // 无障碍接线：说明文本 / 校验反馈 / 校验失败语义
        $attrs = array_merge($attrs, $this->describeAttrs($id), $this->stateAria());

        // enhance 白名单：非法值不输出 data-xf（前端按 data-xf 值分发初始化器，任意值属于未定义行为）
        $enhance = $this->enum($this->get('enhance'), ['choices', 'select2'], '');
        if ($enhance !== '') {
            $enhanceCfg = $this->arrayOpt('enhance_options');
            // 多选原生 select 无空白占位项，Choices/Select2 占位需由插件自身提供；
            // 仅在单选时把 placeholder 注入插件配置，避免「配置有占位却无 DOM 占位项」失效
            if ($this->get('placeholder') && ! $this->get('multiple')) {
                $enhanceCfg['placeholder'] = $this->get('placeholder');
            }
            $attrs['data-xf'] = $enhance;
            $attrs['data-xf-config'] = json_encode(
                $enhanceCfg,
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            );
        }
        $inner = '';
        if ($this->get('placeholder') && ! $this->get('multiple')) {
            $inner .= '<option value="">'.$this->escape($this->get('placeholder')).'</option>';
        }
        $groups = $this->arrayOpt('groups');
        if ($groups !== []) {
            foreach ($groups as $groupLabel => $groupOptions) {
                $inner .= '<optgroup label="'.$this->escape($groupLabel).'">'.$this->renderOptions((array) $groupOptions).'</optgroup>';
            }
        } else {
            $inner .= $this->renderOptions((array) $this->get('options', []));
        }
        $control = '<select'.Html::attrs($attrs).'>'.$inner.'</select>';

        return $this->wrapField($control, $id);
    }
}
