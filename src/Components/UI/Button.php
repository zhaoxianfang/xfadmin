<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 按钮（支持 soft/outline/ghost 风格、图标、加载态 Ladda、链接按钮、模态/抽屉触发）
 *
 * XfAdmin::button(['text' => '保存', 'variant' => 'primary', 'type' => 'submit'])
 * XfAdmin::button(['text' => '删除', 'variant' => 'danger', 'soft' => true, 'icon' => 'ti ti-trash'])
 * XfAdmin::button(['text' => '打开', 'toggle' => 'modal', 'target' => '#my-modal'])
 * XfAdmin::button(['text' => '提交', 'ladda' => true])   // 点击自动转圈
 */
class Button extends Component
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
            'variant' => 'primary',
            'type' => 'button',
            'href' => null,
            'size' => null,       // sm | lg
            'soft' => false,
            'outline' => false,
            'ghost' => false,
            'rounded' => false,      // rounded-pill
            'icon' => null,
            'icon_only' => false,
            'label' => null,       // 无障碍名：icon_only 按钮或纯图标场景必须提供
            'disabled' => false,
            'ladda' => false,
            'toggle' => null,       // modal | offcanvas | collapse | dropdown
            'target' => null,
            'title' => null,       // 原生 title（悬停提示 + 无可见文案时的可访问名回退）
            'onclick' => null,
        ];
    }

    /**
     * assets（protected实例方法）
     *
     * @return array result
     */
    protected function assets(): array
    {
        return $this->get('ladda') ? ['ladda'] : [];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        // variant 白名单（拼 btn-*/btn-soft-*/btn-outline-*/btn-ghost-* 类），
        // 含 outline-* 描边变体，非法值回退默认 primary
        $variant = $this->enum($this->get('variant'), array_merge(self::ENUM_VARIANT, self::ENUM_VARIANT_OUTLINE), 'primary');
        $style = 'btn-'.$variant;
        if ($this->get('soft')) {
            $style = 'btn-soft-'.$variant;
        } elseif ($this->get('outline')) {
            $style = 'btn-outline-'.$variant;
        } elseif ($this->get('ghost')) {
            $style = 'btn-ghost-'.$variant;
        }
        $class = Html::cls('btn', $style, [
            'btn-'.$this->enum($this->get('size'), self::ENUM_SIZE, 'lg') => (bool) $this->get('size'),
            'rounded-pill' => $this->get('rounded'),
            'btn-icon' => $this->get('icon_only'),
            'ladda-button' => $this->get('ladda'),
            'disabled' => $this->get('disabled') && $this->get('href'),
        ]);

        $attrs = ['class' => $class];
        // 无障碍：图标按钮必须有可访问名称（aria-label），优先级 label > text > title。
        // 若三者皆为空（纯图标且未给 label/title），退化为「用图标语义作兜底名」而非输出无名按钮，
        // 保证任何按钮在屏幕阅读器中至少有可读名称（a11y 基线，见 tests/audit.php 断言）。
        $accessibleName = trim($this->scalarOpt('label', $this->scalarOpt('text', $this->scalarOpt('title'))));
        if ($accessibleName === '') {
            $iconName = $this->scalarText($this->get('icon'));
            if ($iconName !== '') {
                $segments = preg_split('/\s+/', trim($iconName)) ?: [];
                $accessibleName = (string) preg_replace('/^ti-(?:ti-)?/', '', (string) end($segments));
            }
        }
        if ($this->get('icon_only') || $this->scalarOpt('text') === '') {
            if ($accessibleName !== '') {
                $attrs['aria-label'] = $accessibleName;
            }
        }
        if ($this->get('title') !== null) {
            $attrs['title'] = $this->scalarOpt('title');
        }
        if ($this->get('ladda')) {
            $attrs['data-xf'] = 'ladda';
            $attrs['data-style'] = 'zoom-out';
        }
        if ($this->get('toggle')) {
            $attrs['data-bs-toggle'] = $this->get('toggle');
            if ($this->get('target')) {
                $attrs['data-bs-target'] = $this->get('target');
            }
        }
        if ($this->get('onclick')) {
            $attrs['onclick'] = $this->get('onclick');
        }
        // 图标默认为装饰性（aria-hidden），可访问名由按钮自身的 aria-label/label 承载，
        // 避免屏幕阅读器把「ti ti-trash」这类字体图标类名念出来
        $icon = $this->get('icon') ? '<i class="'.$this->iconClass($this->get('icon')).($this->get('icon_only') || $this->get('text') === '' ? '"' : ' me-1"').' aria-hidden="true"></i>' : '';
        $label = $this->get('ladda') ? '<span class="ladda-label">'.$icon.$this->escape($this->get('text')).'</span>' : $icon.$this->escape($this->get('text'));

        if ($this->get('href') !== null) {
            $attrs['href'] = $this->safeUrl($this->get('href'));
            $attrs['role'] = 'button';
            // 链接按钮禁用态：补充 aria-disabled 与 tabindex=-1，避免禁用链接仍可被键盘聚焦/回车激活
            if ($this->get('disabled')) {
                $attrs['aria-disabled'] = 'true';
                $attrs['tabindex'] = '-1';
            }

            return '<a'.$this->attrs($attrs).'>'.$label.'</a>';
        }
        $attrs['type'] = $this->get('type');
        $attrs['disabled'] = (bool) $this->get('disabled');

        return '<button'.$this->attrs($attrs).'>'.$label.'</button>';
    }
}
