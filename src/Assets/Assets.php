<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Assets;

use zxf\XfAdmin\Support\Html;

/**
 * 资源管理器（单例）
 *
 * - 组件在渲染时按需声明所依赖的插件（plugin）
 * - 同一插件 / 同一文件无论被多少个组件引用，最终只输出一次
 * - 自动处理插件间依赖（如 select2 依赖 jquery）
 * - head() 输出 CSS 与主题配置脚本；scripts() 输出 JS 与内联初始化脚本
 */
final class Assets
{
    private static ?self $instance = null;

    private string $baseUrl = '/zxf/xfadmin';

    private ?string $version = null;

    /** CSP nonce（null 表示不输出 nonce 属性；设置后所有 script/style 标签统一携带） */
    private ?string $nonce = null;

    /** @var array<string,bool> 已加载插件 */
    private array $plugins = [];

    /** @var array<string,bool> css 文件（有序去重） */
    private array $css = [];

    /** @var array<string,bool> js 文件（有序去重） */
    private array $js = [];

    /** @var array<string,string> 内联 JS（key 去重） */
    private array $inlineJs = [];

    /** @var array<string,string> 内联 CSS（key 去重） */
    private array $inlineCss = [];

    private bool $headRendered = false;

    private bool $scriptsRendered = false;

    /** head() 已输出的 CSS（用于 scripts() 兜底补输出渲染期新注册的 CSS） */
    private array $headCssEmitted = [];

    /** head() 已输出的内联 CSS key */
    private array $headInlineCssEmitted = [];

    /**
     * 插件注册表：name => [css[], js[], deps[]]
     * 路径均相对于资源根目录
     */
    public const PLUGINS = [
        'jquery' => ['js' => ['plugins/jquery/jquery.min.js']],
        'moment' => ['js' => ['plugins/moment/moment.min.js']],
        'lucide' => ['js' => ['plugins/lucide/lucide.min.js']],

        // 表格
        'datatables' => [
            'css' => [
                'plugins/datatables/buttons.bootstrap5.min.css',
                'plugins/datatables/responsive.bootstrap5.min.css',
                'plugins/datatables/fixedHeader.bootstrap5.min.css',
                'plugins/datatables/select.bootstrap5.min.css',
            ],
            'js' => [
                'plugins/datatables/dataTables.min.js',
                'plugins/datatables/dataTables.bootstrap5.min.js',
                'plugins/datatables/dataTables.buttons.min.js',
                'plugins/datatables/buttons.bootstrap5.min.js',
                'plugins/datatables/jszip.min.js',
                'plugins/datatables/buttons.html5.min.js',
                'plugins/datatables/buttons.print.min.js',
                'plugins/datatables/dataTables.responsive.min.js',
                'plugins/datatables/responsive.bootstrap5.min.js',
                'plugins/datatables/dataTables.fixedHeader.min.js',
                'plugins/datatables/fixedHeader.bootstrap5.min.js',
                'plugins/datatables/dataTables.select.min.js',
                'plugins/datatables/select.bootstrap5.min.js',
            ],
        ],
        'datatables-pdf' => [
            'js' => ['plugins/datatables/pdfmake.min.js', 'plugins/datatables/vfs_fonts.js'],
            'deps' => ['datatables'],
        ],

        // 图表
        'apexcharts' => ['js' => ['plugins/apexcharts/apexcharts.min.js']],
        'apextree' => ['js' => ['plugins/apextree/apextree.min.js']],
        // 注意：apexsankey 依赖 @svgdotjs/svg.js v3，但 apexcharts 内置旧版 svg.js 同样占用
        // window.SVG，二者同页共存会互相破坏（draggable 缺失 / parser Error）。因此这里不走 deps，
        // 而是按「前置护栏 → svg.js v3 → apexsankey（UMD 加载时闭包捕获 v3）→ 后置护栏恢复」顺序加载。
        'apexsankey' => ['js' => [
            'js/plugins/apexsankey/svg-guard-pre.js',
            'plugins/svgdotjs/svg.min.js',
            'js/plugins/apexsankey/apexsankey.min.js',
            'js/plugins/apexsankey/svg-guard-post.js',
        ]],
        // 二维码（qrcode-generator，DataTable qr 单元格渲染器按需依赖）
        'qrcode' => ['js' => ['js/plugins/qrcode/qrcode.min.js']],
        'echarts' => ['js' => ['plugins/echarts/echarts.min.js']],
        'svgdotjs' => ['js' => ['plugins/svgdotjs/svg.min.js']],

        // 地图
        'jsvectormap' => [
            'css' => ['plugins/jsvectormap/jsvectormap.min.css'],
            'js' => ['plugins/jsvectormap/jsvectormap.min.js'],
        ],
        'jsvectormap-world' => ['js' => ['plugins/jsvectormap/world.js', 'plugins/jsvectormap/world-merc.js'], 'deps' => ['jsvectormap']],
        'leaflet' => ['css' => ['plugins/leaflet/leaflet.css'], 'js' => ['plugins/leaflet/leaflet.js']],

        // 表单
        'choices' => ['css' => ['plugins/choices/choices.min.css'], 'js' => ['plugins/choices/choices.min.js']],
        'select2' => ['css' => ['plugins/select2/select2.min.css'], 'js' => ['plugins/select2/select2.min.js'], 'deps' => ['jquery']],
        'daterangepicker' => [
            'css' => ['plugins/daterangepicker/daterangepicker.css'],
            'js' => ['plugins/daterangepicker/daterangepicker.js'],
            'deps' => ['jquery', 'moment'],
        ],
        'nouislider' => [
            'css' => ['plugins/nouislider/nouislider.min.css'],
            'js' => ['plugins/nouislider/nouislider.min.js', 'plugins/wnumb/wNumb.min.js'],
        ],
        'pickr' => ['css' => ['plugins/pickr/classic.min.css', 'plugins/pickr/monolith.min.css', 'plugins/pickr/nano.min.css'], 'js' => ['plugins/pickr/pickr.min.js']],
        'inputmask' => ['js' => ['plugins/inputmask/inputmask.min.js']],
        'typeahead' => ['js' => ['plugins/typeahead/typeahead.bundle.min.js'], 'deps' => ['jquery', 'handlebars']],
        'handlebars' => ['js' => ['plugins/handlebars/handlebars.min.js']],
        'tagify' => ['css' => ['plugins/tagify/tagify.css'], 'js' => ['js/plugins/tagify/tagify.js']],

        // 编辑器
        'quill' => [
            'css' => ['plugins/quill/quill.core.css', 'plugins/quill/quill.snow.css', 'plugins/quill/quill.bubble.css'],
            'js' => ['plugins/quill/quill.js'],
        ],
        'summernote' => [
            'css' => ['plugins/summernote/summernote-bs5.min.css'],
            'js' => ['plugins/summernote/summernote-bs5.min.js'],
            'deps' => ['jquery'],
        ],

        // 上传
        'dropzone' => ['css' => ['plugins/dropzone/dropzone.css'], 'js' => ['plugins/dropzone/dropzone-min.js']],
        'filepond' => [
            'css' => ['plugins/filepond/filepond.min.css', 'plugins/filepond/filepond-plugin-image-preview.min.css'],
            'js' => [
                'plugins/filepond/filepond-plugin-file-encode.min.js',
                'plugins/filepond/filepond-plugin-file-validate-size.min.js',
                'plugins/filepond/filepond-plugin-image-exif-orientation.min.js',
                'plugins/filepond/filepond-plugin-image-preview.min.js',
                'plugins/filepond/filepond.min.js',
            ],
        ],

        // 交互 / 杂项
        'sweetalert2' => ['css' => ['plugins/sweetalert2/sweetalert2.min.css'], 'js' => ['plugins/sweetalert2/sweetalert2.min.js']],
        'sortablejs' => ['js' => ['plugins/sortablejs/Sortable.min.js']],
        'simplebar' => ['css' => ['plugins/simplebar/simplebar.min.css'], 'js' => ['plugins/simplebar/simplebar.min.js']],
        'masonry' => ['js' => ['plugins/masonry/masonry.pkgd.min.js']],
        'dragsort' => ['js' => ['js/plugins/dragsort/dragsort.js']],
        'jstree' => ['css' => ['plugins/jstree/style.min.css'], 'js' => ['plugins/jstree/jstree.min.js'], 'deps' => ['jquery']],
        'muuri' => ['js' => ['plugins/web-animations/web-animations.min.js', 'plugins/muuri/muuri.min.js']],
        'glightbox' => ['css' => ['plugins/glightbox/glightbox.min.css'], 'js' => ['plugins/glightbox/glightbox.min.js']],
        'clipboard' => ['js' => ['plugins/clipboard/clipboard.min.js']],
        'tourguide' => ['css' => ['plugins/tourguidejs/tour.min.css'], 'js' => ['plugins/tourguidejs/tour.js']],
        'ladda' => ['css' => ['plugins/ladda/ladda.min.css'], 'js' => ['plugins/ladda/spin.min.js', 'plugins/ladda/ladda.min.js']],
        'fullcalendar' => ['js' => ['plugins/fullcalendar/index.global.min.js']],
        'animate' => ['css' => ['plugins/animate/animate.min.css']],
        'spinkit' => ['css' => ['plugins/spinkit/spinkit.min.css']],
        'pdfjs' => ['js' => ['plugins/pdfjs/pdf.min.js']],
        'tinycon' => ['js' => ['plugins/tinycon/tinycon.min.js']],
        'diff' => ['js' => ['plugins/diff/diff.min.js']],
        // DIY 可视化布局器（拖拽 + 属性面板 + 服务端实时预览）
        'diy' => [
            'css' => ['css/xfadmin-diy.css'],
            'js' => ['js/xfadmin-diy.js'],
            'deps' => ['sortablejs'],
        ],
    ];

    /**
     * construct（private实例方法）
     *
     * @return mixed 渲染结果 / 组件实例或配置
     */
    private function __construct() {}

    /**
     * instance（public静态方法）
     *
     * @return self result
     */
    public static function instance(): self
    {
        return self::$instance ??= new self;
    }

    /** 重置（多次完整页面渲染 / 测试场景）；保留 baseUrl / version 配置 */
    public static function reset(): self
    {
        $old = self::$instance;
        $new = new self;
        if ($old !== null) {
            $new->baseUrl = $old->baseUrl;
            $new->version = $old->version;
        }

        return self::$instance = $new;
    }

    /**
     * 清空已收集的资源状态（插件/CSS/JS/内联代码/输出标记），保留 baseUrl 与 version。
     *
     * 完整文档组件（Page / AuthPage 等）输出文档后自动调用，保证同一请求中
     * 渲染多个完整页面（邮件、PDF、测试等场景）时互不污染、不重复引用。
     */
    public function resetCollected(): self
    {
        $this->plugins = [];
        $this->css = [];
        $this->js = [];
        $this->inlineJs = [];
        $this->inlineCss = [];
        $this->headRendered = false;
        $this->scriptsRendered = false;
        $this->headCssEmitted = [];
        $this->headInlineCssEmitted = [];

        return $this;
    }

    /**
     * set Base Url（public实例方法）
     *
     * @param  string  $url  url
     * @return self result
     */
    public function setBaseUrl(string $url): self
    {
        $this->baseUrl = rtrim($url, '/');

        return $this;
    }

    /**
     * base Url（public实例方法）
     *
     * @return string result
     */
    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * set Version（public实例方法）
     *
     * @param  ?string  $version  version
     * @return self result
     */
    public function setVersion(?string $version): self
    {
        $this->version = $version;

        return $this;
    }

    /**
     * 设置 CSP nonce（用于严格 CSP 环境下的 script-src 'nonce-xxx' 策略）
     *
     * 默认 null（不输出 nonce 属性），因此对未启用 CSP 的项目零行为变化；
     * 设置后 head()/scripts() 输出的每个 <script>/<style> 标签都会携带 nonce。
     *
     * @param  ?string  $nonce  nonce 值（null 关闭；非法字符自动忽略以保证属性安全）
     */
    public function setNonce(?string $nonce): self
    {
        $nonce = $nonce === null ? null : trim($nonce);
        // nonce 只允许 base64 字符集（含 URL-safe 变体），其余一律忽略，避免属性注入
        $this->nonce = ($nonce === null || $nonce === '' || preg_match('/^[A-Za-z0-9+\/=_-]+$/', $nonce) !== 1) ? null : $nonce;

        return $this;
    }

    /** 当前 nonce（未设置返回 null） */
    public function nonce(): ?string
    {
        return $this->nonce;
    }

    /** nonce 属性片段（未设置时为空串，保证零行为变化） */
    private function nonceAttr(): string
    {
        return $this->nonce === null ? '' : ' nonce="'.Html::escape($this->nonce).'"';
    }

    /** 生成资源完整 URL */
    public function url(string $path): string
    {
        if (preg_match('#^(https?:)?//#', $path)) {
            return $path;
        }
        $rel = ltrim($path, '/');
        // 归一化：当传入的 path 以资源基址开头（如组件对「已被 asset() 过」的 URL 再次 asset，
        // 或 Demo 传入了完整 URL）时，截取基址之后的真实相对路径，避免 /zxf/xfadmin 被拼接两遍。
        // 仅匹配「开头」，避免 images/zxf/xfadmin/logo.png 这类合法路径被误截断。
        $base = ltrim($this->baseUrl, '/');
        if ($base !== '') {
            $marker = $base.'/';
            if (str_starts_with($rel, $marker)) {
                $rel = substr($rel, strlen($marker));
            }
            // 去掉随二次 asset 误带入的版本号，统一在末尾追加
            if (str_contains($rel, '?')) {
                $rel = preg_replace('/\?.*$/', '', $rel);
            }
        }
        $url = $this->baseUrl.'/'.$rel;

        return $this->version ? $url.(str_contains($url, '?') ? '&' : '?').'v='.rawurlencode($this->version) : $url;
    }

    /** 声明需要某插件（自动解析依赖、去重） */
    public function plugin(string ...$names): self
    {
        // 循环依赖检测：A→B→A 之类的依赖环会因递归调用导致栈溢出（致命错误），
        // 用解析栈标记正在处理的插件，命中环时跳过以防崩溃。
        static $resolving = [];
        foreach ($names as $name) {
            if (isset($this->plugins[$name])) {
                continue;
            }
            $def = self::PLUGINS[$name] ?? null;
            if ($def === null) {
                continue;
            }
            if (isset($resolving[$name])) {
                // 检测到循环依赖，跳过该插件及其依赖，避免无限递归
                continue;
            }
            $resolving[$name] = true;
            $this->plugins[$name] = true;
            foreach ($def['deps'] ?? [] as $dep) {
                $this->plugin($dep);
            }
            foreach ($def['css'] ?? [] as $css) {
                $this->css($css);
            }
            foreach ($def['js'] ?? [] as $js) {
                $this->js($js);
            }
            unset($resolving[$name]);
        }

        return $this;
    }

    /**
     * has Plugin（public实例方法）
     *
     * @param  string  $name  name
     * @return bool result
     */
    public function hasPlugin(string $name): bool
    {
        return isset($this->plugins[$name]);
    }

    /** 追加 css 文件（去重） */
    public function css(string $path): self
    {
        $this->css[$path] = true;

        return $this;
    }

    /** 追加 js 文件（去重） */
    public function js(string $path): self
    {
        $this->js[$path] = true;

        return $this;
    }

    /** 追加内联 JS；指定 $key 可实现"同 key 只输出一次"；未指定 key 时按代码内容去重（同一段代码只输出一次） */
    public function inlineJs(string $code, ?string $key = null): self
    {
        $this->inlineJs[$key ?? ('__'.md5($code))] = $code;

        return $this;
    }

    /** 追加内联 CSS；指定 $key 可实现"同 key 只输出一次"；未指定 key 时按代码内容去重 */
    public function inlineCss(string $code, ?string $key = null): self
    {
        $this->inlineCss[$key ?? ('__'.md5($code))] = $code;

        return $this;
    }

    /**
     * 渲染 <head> 资源：主题配置脚本 + vendor/app CSS + 插件 CSS + 内联 CSS
     */
    public function head(): string
    {
        $this->headRendered = true;

        $nonce = $this->nonceAttr();
        $html = '<script src="'.Html::escape($this->url('js/config.js')).'"'.$nonce.'></script>'."\n";
        $html .= '<link href="'.Html::escape($this->url('css/vendors.min.css')).'" rel="stylesheet" type="text/css"'.$nonce.'>'."\n";

        foreach (array_keys($this->css) as $css) {
            $html .= '<link href="'.Html::escape($this->url($css)).'" rel="stylesheet" type="text/css"'.$nonce.'>'."\n";
        }
        $html .= '<link href="'.Html::escape($this->url('css/app.min.css')).'" rel="stylesheet" type="text/css"'.$nonce.'>'."\n";
        $html .= '<link href="'.Html::escape($this->url('css/xfadmin.css')).'" rel="stylesheet" type="text/css"'.$nonce.'>'."\n";

        foreach ($this->inlineCss as $css) {
            $html .= '<style'.$nonce.'>'."\n{$css}\n</style>\n";
        }
        // 记录 head() 已输出的 CSS，便于 scripts() 兜底补输出渲染期间新注册的 CSS
        $this->headCssEmitted = array_keys($this->css);
        $this->headInlineCssEmitted = array_keys($this->inlineCss);

        return $html;
    }

    /**
     * 渲染 </body> 前脚本：vendors + 插件 JS + app.js + xfadmin.js + 内联 JS
     * 若渲染 head 之后又有新的 CSS 注册（组件在 head 之后渲染），此处兜底补输出
     */
    public function scripts(): string
    {
        $this->scriptsRendered = true;
        $nonce = $this->nonceAttr();
        $html = '';

        $html .= '<script src="'.Html::escape($this->url('js/vendors.min.js')).'"'.$nonce.'></script>'."\n";

        foreach (array_keys($this->js) as $js) {
            $html .= '<script src="'.Html::escape($this->url($js)).'"'.$nonce.'></script>'."\n";
        }
        $html .= '<script src="'.Html::escape($this->url('js/app.js')).'"'.$nonce.'></script>'."\n";
        $html .= '<script src="'.Html::escape($this->url('js/xfadmin.js')).'"'.$nonce.'></script>'."\n";

        // 兜底：head() 之后组件渲染期新注册的 CSS / 内联 CSS（避免插件样式丢失）
        foreach (array_keys($this->css) as $css) {
            if (! in_array($css, $this->headCssEmitted, true)) {
                $html .= '<link href="'.Html::escape($this->url($css)).'" rel="stylesheet" type="text/css"'.$nonce.'>'."\n";
            }
        }
        foreach ($this->inlineCss as $key => $css) {
            if (! in_array($key, $this->headInlineCssEmitted, true)) {
                $html .= '<style'.$nonce.'>'."\n{$css}\n</style>\n";
            }
        }
        foreach ($this->inlineJs as $js) {
            $html .= '<script'.$nonce.'>'."\n{$js}\n</script>\n";
        }

        return $html;
    }

    /** 收集到的 css 列表（相对路径） */
    public function cssFiles(): array
    {
        return array_keys($this->css);
    }

    /** 收集到的 js 列表（相对路径） */
    public function jsFiles(): array
    {
        return array_keys($this->js);
    }
}
