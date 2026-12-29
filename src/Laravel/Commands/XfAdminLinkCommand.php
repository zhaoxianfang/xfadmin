<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Laravel\Commands;

use Illuminate\Console\Command;
use zxf\XfAdmin\Laravel\AssetController;

/**
 * 建立 public/{assets_url} → vendor 资源的软链
 *
 * 适用场景：生产 Nginx 对带扩展名的静态请求直接 return 404 / try_files $uri =404，
 * 不交给 index.php（此时 AssetController 与早期直通都执行不到）。
 * 软链不复制任何文件，磁盘上始终只有 vendor/zxf/xfadmin/resources/assets 一份资源，
 * composer 升级后自动生效，无需重新发布。
 */
class XfAdminLinkCommand extends Command
{
    protected $signature = 'xfadmin:link {--force : 目标已存在时强制重建}';

    protected $description = '将 public 资源入口软链到 vendor/zxf/xfadmin/resources/assets（不复制文件）';

    /**
     * 执行软链建立
     */
    public function handle(): int
    {
        $prefix = AssetController::prefix();
        if ($prefix === '' || preg_match('#^https?://#', $prefix) === 1) {
            $this->error('当前 assets_url 为远程 CDN 或空，无需建立本地软链：'.$prefix);

            return 1;
        }

        $target = realpath(dirname(__DIR__, 3).'/resources/assets');
        $link = public_path($prefix);

        if ($target === false || ! is_dir($target)) {
            $this->error('包内资源目录不存在：vendor/zxf/xfadmin/resources/assets');

            return 1;
        }

        if (is_link($link)) {
            if (realpath($link) === $target) {
                $this->info('软链已存在且指向 vendor：'.$link.' -> '.$target);

                return 0;
            }
            if (! $this->option('force')) {
                $this->error('软链已指向其它位置：'.$link.' -> '.readlink($link).'（加 --force 覆盖）');

                return 1;
            }
            if (! @unlink($link)) {
                $this->error('无法移除旧软链：'.$link);

                return 1;
            }
        } elseif (is_dir($link)) {
            $this->error('public/'.$prefix.' 是已发布的实体目录，请先移除后再执行软链（避免遮蔽 vendor 新版本）');

            return 1;
        } elseif (file_exists($link)) {
            $this->error('目标路径已存在非目录文件：'.$link);

            return 1;
        }

        $parent = dirname($link);
        if (! is_dir($parent) && ! @mkdir($parent, 0755, true) && ! is_dir($parent)) {
            $this->error('无法创建父目录：'.$parent);

            return 1;
        }

        $relativeTarget = $this->relativePath($parent, $target);
        if (! @symlink($relativeTarget, $link)) {
            $this->error('创建软链失败，请检查 public 目录写权限：'.$link);

            return 1;
        }

        $this->info('已建立软链（不复制文件）：'.$link.' -> '.$relativeTarget);
        $this->comment('验证：curl -I "'.($prefix[0] === '/' ? '' : '/').$prefix.'/js/config.js?v='.\zxf\XfAdmin\XfAdmin::VERSION.'"');

        return 0;
    }

    /**
     * 计算从 $from 目录到 $to 目录的相对路径
     */
    private function relativePath(string $from, string $to): string
    {
        $fromParts = array_values(array_filter(explode(DIRECTORY_SEPARATOR, str_replace('\\', '/', realpath($from) ?: $from))));
        $toParts = array_values(array_filter(explode(DIRECTORY_SEPARATOR, str_replace('\\', '/', $to))));
        while ($fromParts !== [] && $toParts !== [] && $fromParts[0] === $toParts[0]) {
            array_shift($fromParts);
            array_shift($toParts);
        }

        return str_repeat('..'.DIRECTORY_SEPARATOR, count($fromParts)).implode(DIRECTORY_SEPARATOR, $toParts);
    }
}
