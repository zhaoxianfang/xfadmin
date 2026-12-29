# 部署

## 1. 部署方式选择

| 方式 | 适用场景 | 性能 | 维护成本 |
|---|---|---|---|
| **自托管路由（直接使用 vendor，推荐）** | Laravel 全部场景 | 高（ETag + 一年强缓存，命中 304 零流量） | 零维护，升级 composer 即生效 |
| **发布到 public**（可选） | 需要 Web 服务器直出时 | 最高 | 每次升级须重新 `--force` 发布 |
| **CDN** | 多机房 / 大流量 | 最高 | 需同步资源 |

## 2. Laravel 部署

### 2.1 资源：默认不发布到 public

本包自托管路由直接从 `vendor/zxf/xfadmin/resources/assets` 提供资源，无需执行
`vendor:publish --tag=xfadmin-assets`，也**不要**把资源复制到 `public/zxf/xfadmin`。
历史发布目录会优先被 Web 服务器直出并遮蔽 vendor 新版本，应移除：

```bash
# 若历史上发布过，请移除（git 跟踪时用 git rm -r public/zxf/xfadmin）
php artisan vendor:publish --tag=xfadmin-config       # 仅首次覆盖配置时需要
```

### 2.2 生产优化

```bash
php artisan optimize:clear   # 每次升级 vendor 后必须先清缓存（含过期 route:cache）
php artisan config:cache
php artisan route:cache      # 本包资源路由用控制器方法，兼容
php artisan view:cache
php artisan optimize
php artisan xfadmin:doctor   # 验证版本 / public 遮蔽 / 自托管路由 / 缓存新鲜度
```

⚠️ 修改 `config/xfadmin.php` 或升级 `zxf/xfadmin` 后必须 `php artisan optimize:clear` 再重新缓存；
否则过期的 `route:cache` 会让 `/zxf/xfadmin/*` 返回 404 HTML，浏览器报
`Refused to apply style / execute script (MIME type text/html)`。详见 [问题排查 §0](04-troubleshooting.md#0-静态资源-404--refused-to-apply-style-or-execute-scriptmime-texthtml)。

### 2.3 Nginx 配置（生产必看：静态扩展名直达 vendor）

**先诊断生产 Nginx 是否把静态扩展名挡在 PHP 之外**：

```bash
curl -I "https://your-domain.com/random/foo.js"
# 若返回 404 text/html（而非进入 Laravel 的 404 页或由 PHP 处理），
# 说明 Nginx 对所有 .js/.css/.jpg 请求直接 404，根本不会执行 AssetController 或早期直通。
```

生产环境推荐直接把 `/zxf/xfadmin/` 用 `alias` 指向 **vendor 目录**（不复制到 public，
composer 升级即生效，零 PHP 开销，且不受 route:cache / package discovery 影响）：

```nginx
location ^~ /zxf/xfadmin/ {
    # 指向 composer 安装的包内资源目录（按实际项目路径调整）
    alias /var/www/yoc/vendor/zxf/xfadmin/resources/assets/;
    expires 1y;
    add_header Cache-Control "public, immutable";
    add_header X-XfAdmin-Asset "hit-nginx-vendor";
    try_files $uri =404;

    # 安全：只允许静态资源扩展名
    location ~* \.(php|env|log|sql)$ { deny all; }
}

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

**无法修改 Nginx 时**，可用软链方案（同样不复制文件，磁盘上只有 vendor 一份资源）：

```bash
php artisan xfadmin:link          # public/zxf/xfadmin -> ../vendor/zxf/xfadmin/resources/assets
php artisan xfadmin:doctor        # 应显示「软链指向 vendor」[OK]
```

若 Nginx 已放行静态扩展名请求到 `index.php`（标准 Laravel `try_files`），
则由 `AssetController`（`X-XfAdmin-Asset: hit`）或 Composer 自动加载阶段早期直通
（`X-XfAdmin-Asset: hit-early`）直接从 vendor 提供资源，无需上述 `alias` 或软链。

## 3. ThinkPHP 部署

```bash
php think xfadmin:publish --force
php think clear
```

⚠️ ThinkPHP **没有**自托管路由 —— 未发布资源会全部 404，**必须发布**。

## 4. CDN 部署

```php
// config/xfadmin.php
'assets_url' => 'https://cdn.example.com/xfadmin',
```

- `assets_url` 含 `http(s)://` 时，Laravel **不再注册**自托管路由；
- 需自行把 `resources/assets/` 同步到 CDN 对应路径；
- 建议开启 CDN 的压缩与 HTTP/2。

## 5. 版本与缓存刷新

资源 URL 末尾追加 `?v={version}`：

```php
'version' => '1.0.8',
```

升级包版本后：

1. 改 `version`（或设为与包版本一致）；
2. 若用发布方式，重新 `vendor:publish --force`；
3. 若用 CDN，刷新 CDN 缓存。

> `Assets::url()` 对已含版本号的路径具备幂等性，二次 `asset()` 不会叠加 `?v=`。

## 6. 目录权限

```bash
# Laravel
chown -R www-data:www-data public/zxf/xfadmin
chmod -R 755 public/zxf/xfadmin
```

只读即可，无需写权限。

## 7. 环境变量建议

```env
# .env
XFADMIN_ASSETS_URL=/zxf/xfadmin
XFADMIN_VERSION=1.0.8
```

```php
// config/xfadmin.php
'assets_url' => env('XFADMIN_ASSETS_URL', '/zxf/xfadmin'),
'version'    => env('XFADMIN_VERSION', '1.0.8'),
```

## 8. 多环境配置

| 环境 | 建议 |
|---|---|
| 本地开发 | 不发布，用自托管路由（Laravel）或 `php -S` + `demo/router.php` |
| 测试/预发 | 发布资源，开启 `route:cache` |
| 生产 | 发布资源 + CDN + `optimize` |

## 9. 部署检查清单

- [ ] PHP ≥ 8.2
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] 资源已发布（或 CDN 已同步）且 `/zxf/xfadmin/css/app.min.css` 返回 200
- [ ] `assets_url` 与实际路径一致
- [ ] `version` 已更新（刷新浏览器缓存）
- [ ] 配置缓存已清理/重建
- [ ] 页面输出的 `<html>` 含 `data-skin` / `data-bs-theme` 等属性
- [ ] 无 JS 控制台错误（浏览器 F12 检查）
- [ ] 表格 AJAX 接口在已登录状态下返回 200（非 302 到登录页）

## 10. 回滚

1. 恢复上一版本的 `vendor/zxf/xfadmin`；
2. 重新发布资源（`--force`）；
3. `php artisan optimize:clear`；
4. 清 CDN 缓存。
