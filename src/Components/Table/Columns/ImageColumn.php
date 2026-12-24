<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use Closure;
use Throwable;
use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Support\Html;
use zxf\XfAdmin\XfAdmin;

/**
 * 图片列（缩略图 + 灯箱 + 圆角/圆形头像形态）
 *
 * ImageColumn::make('avatar')->label('头像')->circular()->size(40)
 * ImageColumn::make('cover')->label('封面')->width(96)->lightbox()
 *
 * 安全：图片地址统一经 XfAdmin::img() 解析，javascript:/data:text/html 等
 * 危险协议会被拦截为透明占位图（与全包 img 处理语义一致）。
 */
class ImageColumn extends Column
{
    protected function defaults(): array
    {
        return parent::defaults() + [
            'size' => 40,      // 边长（px）
            'circular' => false,   // 圆形（头像）
            'rounded' => true,    // 圆角
            'lightbox' => true,    // 点击放大（依赖 glightbox）
            'fit' => 'cover',  // object-fit：cover | contain
            'empty' => null,   // 无图时占位图（null = 包内默认占位）
        ];
    }

    /** 边长（px，8~200 夹紧） */
    public function size(int $size): static
    {
        $this->options['size'] = max(8, min(200, $size));

        return $this;
    }

    /** 圆形（头像形态） */
    public function circular(bool $circular = true): static
    {
        $this->options['circular'] = $circular;

        return $this;
    }

    /** 点击放大 */
    public function lightbox(bool $lightbox = true): static
    {
        $this->options['lightbox'] = $lightbox;

        return $this;
    }

    public function toArray(): array
    {
        $config = parent::toArray();

        $field = $this->getName();
        $userFormat = $this->options['format'];
        $size = (int) $this->options['size'];
        $circular = (bool) $this->options['circular'];
        $rounded = (bool) $this->options['rounded'];
        $lightbox = (bool) $this->options['lightbox'];
        $fit = in_array($this->options['fit'], ['cover', 'contain'], true) ? (string) $this->options['fit'] : 'cover';
        $empty = $this->options['empty'];

        $config['format'] = static function (mixed $row) use ($field, $userFormat, $size, $circular, $rounded, $lightbox, $fit, $empty): string {
            $value = is_array($row) ? Html::get($row, $field) : (is_object($row) ? ($row->{$field} ?? null) : null);
            if ($userFormat instanceof Closure) {
                $value = $userFormat($value, $row);
            }
            if (! is_scalar($value) || (string) $value === '') {
                if ($empty === null) {
                    return '<span class="text-muted">-</span>';
                }
                $value = (string) $empty;
            }
            try {
                $src = XfAdmin::img((string) $value);
            } catch (Throwable) {
                $src = XfAdmin::img('');
            }
            $class = Html::cls('xf-col-img', [
                'rounded-circle' => $circular,
                'rounded' => ! $circular && $rounded,
            ]);
            $style = 'width:'.$size.'px;height:'.$size.'px;object-fit:'.$fit.';';
            $img = '<img src="'.Html::escape($src).'" class="'.$class.'" style="'.$style.'" alt="" loading="lazy">';
            if (! $lightbox) {
                return $img;
            }

            // 灯箱：href 指向原图，由 glightbox 接管（未加载插件时降级为普通链接）
            return '<a href="'.Html::escape($src).'" class="xf-col-img-link" data-glightbox="true" aria-label="查看大图">'.$img.'</a>';
        };
        $config['raw'] = true;

        return $config;
    }
}
