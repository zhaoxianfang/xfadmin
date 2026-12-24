<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Actions\Action;
use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Concerns\HasSchema;
use zxf\XfAdmin\Support\Html;

/**
 * 分体动作按钮（对标 Filament SplitButton）
 *
 * 主操作始终可见，次要动作收敛至下拉菜单；所有动作均支持 Action 对象，
 * 自动继承权限（authorize）、可见性（visible）、二次确认与行操作 AJAX 契约，
 * 外观统一复用 Button 组件，避免产出第二套按钮样式。
 *
 * XfAdmin::splitButton([
 *     'text' => '保存',
 *     'variant' => 'primary',
 *     'href' => '/users/create',
 *     'actions' => [
 *         Action::make('保存并继续')->url('/users/store?continue=1'),
 *         Action::make('删除草稿')->variant('danger')->post('/users/{id}')->confirm('确认删除？'),
 *     ],
 * ])
 */
class SplitButton extends Component
{
    use HasSchema;

    /** 语义变体白名单（与主按钮一致） */
    private const VARIANTS = ['primary', 'secondary', 'success', 'info', 'warning', 'danger', 'dark', 'light', 'link'];

    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'text' => '操作',           // 主按钮文案
            'variant' => 'primary',     // 语义变体
            'size' => 'sm',             // sm | lg | null
            'icon' => null,             // 主按钮图标
            'href' => null,             // 主按钮跳转地址（非 GET 动作请用 actions）
            'disabled' => false,        // 是否禁用主按钮与下拉触发
            'actions' => [],            // 下拉动作：Action 对象 / 配置数组 / 分隔线 ['divider' => true]
            'align' => 'end',           // 下拉菜单对齐：start | end
            'menu_class' => null,       // 追加到下拉菜单的类
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $variant = $this->enum($this->get('variant'), self::VARIANTS, 'primary');
        $size = $this->enum($this->get('size'), ['sm', 'lg'], 'sm');
        $disabled = (bool) $this->get('disabled');
        $menuItems = $this->renderMenuItems();
        $schema = $this->renderSchema(null, ['wrapper' => false]);
        $menuHtml = $menuItems.$schema;
        $menuId = $this->resolveId('xf-split').'-menu';

        $primary = Button::make([
            'text' => $this->scalarOpt('text', '操作'),
            'variant' => $variant,
            'size' => $size,
            'icon' => $this->get('icon'),
            'href' => $this->get('href'),
            'disabled' => $disabled,
        ]);

        $toggle = Button::make([
            'variant' => $variant,
            'size' => $size,
            'icon' => 'ti ti-chevron-down',
            'icon_only' => true,
            'label' => '更多操作',
            'disabled' => $disabled || $menuHtml === '',
            'toggle' => 'dropdown',
        ])->attr('aria-haspopup', 'menu')->attr('aria-expanded', 'false');

        $align = $this->enum($this->get('align'), ['start', 'end'], 'end');
        $menuClass = Html::cls('dropdown-menu', 'dropdown-menu-'.$align, $this->scalarOpt('menu_class'));

        return '<div class="btn-group xf-split-button" role="group" aria-label="'.$this->escape($this->scalarOpt('text', '操作')).'">'
            .$primary->render()
            .$toggle->render()
            .($menuHtml !== ''
                ? '<div class="'.$this->escape($menuClass).'" id="'.$this->escape($menuId).'" role="menu">'.$menuHtml.'</div>'
                : '')
            .'</div>';
    }

    /** 渲染下拉动作项（Action 对象走权限/可见性判定并复用其配置） */
    protected function renderMenuItems(): string
    {
        $items = is_array($this->get('actions')) ? $this->get('actions') : [];
        $html = '';
        foreach ($items as $item) {
            if ($item instanceof Action) {
                if (! $item->shouldRender()) {
                    continue;
                }
                // Action 的配置存于受保护 options：基础字段走 toArray()，
                // href/method/confirm 经 __call 无参取值器读取（icon() 等具名方法是 setter，不能无参调用）
                $actionArray = $item->toArray();
                $label = $this->scalarText($actionArray['text'] ?? '');
                $icon = $this->scalarText($actionArray['icon'] ?? '');
                $href = $item->get('href');
                $method = strtoupper($this->scalarText($item->get('method', 'GET')));
                $confirm = $item->get('confirm');
                $disabled = (bool) ($actionArray['disabled'] ?? false);
            } else {
                $item = (array) $item;
                if (! empty($item['divider'])) {
                    $html .= '<hr class="dropdown-divider" role="separator">';

                    continue;
                }
                $label = $this->scalarText($item['text'] ?? $item['label'] ?? '');
                $icon = (string) ($item['icon'] ?? '');
                $href = $item['url'] ?? $item['href'] ?? null;
                $method = strtoupper((string) ($item['method'] ?? 'GET'));
                $confirm = $item['confirm'] ?? null;
                $disabled = ! empty($item['disabled']);
            }
            if ($label === '') {
                continue;
            }
            $iconHtml = $icon !== ''
                ? '<i class="'.$this->escape($this->iconClass($icon)).' me-2" aria-hidden="true"></i>'
                : '';
            $attrs = ['class' => 'dropdown-item'.($disabled ? ' disabled' : ''), 'role' => 'menuitem'];
            if ($disabled) {
                $attrs['aria-disabled'] = 'true';
            }
            if (is_scalar($href) && (string) $href !== '') {
                $safeHref = $this->escape($this->safeUrl((string) $href));
                if ($method === 'GET') {
                    $attrs['href'] = $safeHref;
                    $tag = 'a';
                } else {
                    $attrs['type'] = 'button';
                    $attrs['data-xf-row-action'] = '';
                    $attrs['data-url'] = $safeHref;
                    $attrs['data-method'] = $method;
                    $attrs['data-label'] = $this->escape($label);
                    if (is_scalar($confirm) && (string) $confirm !== '') {
                        $attrs['data-confirm'] = (string) $confirm;
                    }
                    $tag = 'button';
                }
            } else {
                $attrs['type'] = 'button';
                $tag = 'button';
            }
            $html .= '<'.$tag.Html::attrs($attrs).'>'.$iconHtml.$this->text($label).'</'.$tag.'>';
        }

        return $html;
    }
}
