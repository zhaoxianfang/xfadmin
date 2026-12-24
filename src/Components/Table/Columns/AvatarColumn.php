<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Components\Table\Columns\Concerns\CellFormatting;
use zxf\XfAdmin\Support\Html;

/**
 * 头像列（图片 + 主副文案的组合单元格）
 *
 *   AvatarColumn::make('avatar')->nameField('nickname')
 *   AvatarColumn::make('avatar')->nameField('nickname')->subField('email')->size(36)
 *   AvatarColumn::make('avatar')->fallbackIcon('ti ti-user')
 *
 * 图片地址同样经协议白名单校验；无头像时按姓名首字渲染占位圆头像，
 * 避免「一片空白」破坏列表观感。
 */
class AvatarColumn extends Column
{
    use CellFormatting;

    /**
     * 列默认配置
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return parent::defaults() + [
            'name_field' => null,     // 主文案字段（null = 用本列字段）
            'image_field' => null,     // 图片地址字段（null = 用本列字段）
            'sub_field' => null,     // 副文案字段
            'url' => null,     // 点击跳转模板（支持 {field} 占位）
            'size' => 32,       // 头像边长（px）
            'circle' => true,     // 圆形（false = 圆角矩形）
            'fallback_icon' => 'ti ti-user',
            'fallback_variant' => 'primary',
        ];
    }

    /**
     * 输出列配置
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        $config = parent::toArray();
        $field = $this->name;
        $config['cell'] = function (mixed $row) use ($field): string {
            return $this->renderAvatar($row, $field);
        };

        return $config;
    }

    /**
     * 渲染头像单元格
     *
     * @param  mixed  $row  整行数据
     * @param  string  $field  字段名
     * @return string result
     */
    protected function renderAvatar(mixed $row, string $field): string
    {
        $nameField = $this->getOption('name_field');
        $name = $this->textOf(Column::valueOf($row, is_string($nameField) && $nameField !== '' ? $nameField : $field));
        $subField = $this->getOption('sub_field');
        $sub = is_string($subField) && $subField !== '' ? $this->textOf(Column::valueOf($row, $subField)) : '';
        // 图片字段：显式 image_field 优先；否则取本列值，但要求「像地址」才作为图片，
        // 避免把姓名等纯文本当成 src（会触发 404 破图请求）
        $imageField = $this->getOption('image_field');
        $rawImage = $this->textOf(Column::valueOf($row, is_string($imageField) && $imageField !== '' ? $imageField : $field));
        $image = $this->looksLikeUrl($rawImage) ? $this->safeUrl($rawImage, '') : '';
        $size = max(16, min(96, (int) $this->getOption('size')));
        $radiusClass = $this->getOption('circle') ? ' rounded-circle' : ' rounded';

        if ($image !== '') {
            $avatar = '<img src="'.Html::escape($image).'" width="'.$size.'" height="'.$size
                .'" class="xf-cell-avatar'.$radiusClass.' object-fit-cover flex-shrink-0" alt="'
                .Html::escape($name !== '' ? $name : '头像').'" loading="lazy">';
        } else {
            // 无图占位：取姓名首字，保留语义与视觉锚点（aria-hidden 避免重复朗读）
            $initial = $name !== '' ? mb_substr($name, 0, 1, 'UTF-8') : '';
            $variant = (string) $this->getOption('fallback_variant');
            $variant = in_array($variant, ['primary', 'secondary', 'success', 'danger', 'warning', 'info'], true) ? $variant : 'primary';
            $avatar = '<span class="xf-cell-avatar'.$radiusClass.' bg-'.$variant.'-subtle text-'.$variant
                .' d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:'.$size
                .'px;height:'.$size.'px" aria-hidden="true">'
                .($initial !== '' ? Html::escape($initial) : '<i class="'.Html::escape((string) $this->getOption('fallback_icon')).'"></i>')
                .'</span>';
        }

        $body = '<div class="d-flex flex-column lh-sm min-w-0">'
            .'<span class="xf-cell-avatar-name fw-medium text-truncate">'.Html::escape($name !== '' ? $name : '-').'</span>'
            .($sub !== '' ? '<span class="xf-cell-avatar-sub small text-muted text-truncate">'.Html::escape($sub).'</span>' : '')
            .'</div>';
        $inner = '<div class="d-flex align-items-center gap-2 min-w-0">'.$avatar.$body.'</div>';
        $url = $this->getOption('url');
        if (is_string($url) && $url !== '') {
            $href = $this->safeUrl($this->tpl($url, $row));

            return '<a href="'.Html::escape($href).'" class="xf-cell-avatar-link text-decoration-none d-block">'.$inner.'</a>';
        }

        return $inner;
    }

    /**
     * 值是否「像」图片地址
     *
     * 判定：含协议（http(s):/data:image:）、协议相对 //、或以 / ./ ../ 开头、
     * 或带常见图片扩展名。纯文本（如"张三"）判定为否，走首字占位。
     *
     * @param  string  $value  候选值
     * @return bool result
     */
    protected function looksLikeUrl(string $value): bool
    {
        if ($value === '') {
            return false;
        }
        if (preg_match('#^(?:https?:)?//#i', $value) === 1) {
            return true;
        }
        if (preg_match('#^data:image/#i', $value) === 1) {
            return true;
        }
        if (preg_match('#^(?:\.{0,2}/)#', $value) === 1) {
            return true;
        }

        return preg_match('#\.(?:png|jpe?g|gif|webp|svg|bmp|avif)(?:\?|$)#i', $value) === 1;
    }
}
