<?php
namespace TypechoPlugin\Toolbar;

use Typecho\Common;
use Typecho\Plugin as TypechoPlugin;
use Typecho\Plugin\PluginInterface;
use Typecho\Request;
use Typecho\Widget\Helper\Form;
use Widget\Archive;
use Widget\Options;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * 在前台显示管理与编辑入口，沿用 Typecho 原生后台。
 *
 * @package Toolbar
 * @author Dalton
 * @version 1.0.0
 * @link https://github.com/Tamshen/typecho-plugin-toolbar
 * @since 1.3.0
 */
final class Plugin implements PluginInterface
{
    private const VERSION = '1.0.0';

    public static function activate()
    {
        $archive = TypechoPlugin::factory('Widget\\Archive');
        $archive->beforeRender = [self::class, 'pluginBeforeRender'];
        $archive->header = [self::class, 'pluginHeader'];
        $archive->footer = [self::class, 'pluginFooter'];
        return _t('前台编辑工具栏已启用。');
    }

    public static function deactivate()
    {
        // Typecho unregisters the archive hooks; there is no plugin state to clean up.
        return;
    }

    public static function config(Form $form)
    {
        $request = Request::getInstance();
        if ($request->isPost() && rtrim($request->getPathInfo() ?? '', '/') === '/action/plugins-edit'
            && array_key_exists('plugin_update_action', $_POST)) {
            require_once __DIR__ . '/code/update-admin.php';
            $operation = $_POST['plugin_update_action'];
            pluginUpdateHandle(is_string($operation) ? $operation : '');
            return;
        }

        // Typecho only opens the native settings page for plugins with a registered config row.
        $form->addInput(new Form\Element\Hidden('plugin_toolbar_config', null, '1'));
        if (defined('__TYPECHO_ADMIN__') && basename($_SERVER['SCRIPT_NAME'] ?? '') === 'options-plugin.php') {
            require_once __DIR__ . '/code/update-admin.php';
            pluginUpdatePanel($form, self::pluginAsset('update-admin.js'));
        }
    }

    public static function personalConfig(Form $form) {}

    private static function pluginVisible(Archive $archive): bool
    {
        if (defined('__TYPECHO_ADMIN__') || $archive->is('feed') || !User::alloc()->hasLogin()) return false;
        // Older Tamshen builds already render the entire toolbar. Do not inject a second one.
        return Options::alloc()->theme !== 'tamshen' || !function_exists('tamshenGetAdminToolbar');
    }

    public static function pluginBeforeRender(Archive $archive): void
    {
        // Archive renders its template directly; set the HTTP header before emitting HTML.
        if (self::pluginVisible($archive) && !headers_sent()) {
            header('Cache-Control: private, no-store, max-age=0');
        }
    }

    private static function pluginEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function pluginAsset(string $name): string
    {
        return self::pluginEscape(Common::url('Toolbar/code/' . $name, Options::alloc()->pluginUrl) . '?v=' . self::VERSION);
    }

    public static function pluginHeader(string $header, Archive $archive): void
    {
        if (!self::pluginVisible($archive)) return;
        echo '<link rel="stylesheet" href="' . self::pluginAsset('toolbar.css') . '">';
    }

    public static function pluginFooter(Archive $archive): void
    {
        if (!self::pluginVisible($archive)) return;
        $user = User::alloc();
        $options = Options::alloc();
        $links = [[_t('管理后台'), _t('后台'), $options->adminUrl(null, true)]];
        if ($user->pass('contributor', true)) {
            $links[] = [_t('撰写文章'), _t('撰写'), $options->adminUrl('write-post.php', true)];
        }
        $editUrl = '';
        $editLabel = '';
        $isPage = $archive->is('page');
        if (($isPage || $archive->is('post')) && (int) $archive->cid > 0
            && $user->pass($isPage ? 'editor' : 'contributor', true) && $archive->allow('edit')) {
            $editUrl = $options->adminUrl(($isPage ? 'write-page.php' : 'write-post.php') . '?cid=' . (int) $archive->cid, true);
            $editLabel = $isPage ? _t('编辑页面') : _t('编辑文章');
        }
        $account = (string) ($user->screenName ?: $user->name);
        $escape = static fn (string $value): string => self::pluginEscape($value);
        ?>
        <div class="typecho-toolbar-root" data-typecho-toolbar>
            <nav class="typecho-toolbar-bar" aria-label="<?php echo $escape(_t('站点管理')); ?>" data-typecho-toolbar-bar>
                <div class="typecho-toolbar-inner">
                    <div class="typecho-toolbar-actions">
                    <?php foreach ($links as [$label, $compact, $url]): ?>
                        <a href="<?php echo $escape($url); ?>" aria-label="<?php echo $escape($label); ?>">
                            <span class="typecho-toolbar-full"><?php echo $escape($label); ?></span>
                            <span class="typecho-toolbar-compact"><?php echo $escape($compact); ?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php if ($editUrl !== ''): ?>
                        <a href="<?php echo $escape($editUrl); ?>" aria-label="<?php echo $escape($editLabel); ?>" data-typecho-toolbar-edit>
                            <span class="typecho-toolbar-full"><?php echo $escape($editLabel); ?></span>
                            <span class="typecho-toolbar-compact"><?php echo $escape(_t('编辑')); ?></span>
                        </a>
                    <?php endif; ?>
                    </div>
                    <div class="typecho-toolbar-account">
                        <a class="typecho-toolbar-profile" href="<?php echo $escape((string) $options->profileUrl); ?>" title="<?php echo $escape($account); ?>">
                            <span class="typecho-toolbar-full"><?php echo $escape($account); ?></span>
                            <span class="typecho-toolbar-compact"><?php echo $escape(_t('账户')); ?></span>
                        </a>
                        <a href="<?php echo $escape((string) $options->logoutUrl); ?>"><?php echo $escape(_t('退出')); ?></a>
                    </div>
                </div>
            </nav>
            <?php if ($editUrl !== ''): ?>
            <dialog class="typecho-toolbar-editor" id="typecho-toolbar-editor" data-typecho-toolbar-editor aria-labelledby="typecho-toolbar-editor-title" aria-describedby="typecho-toolbar-editor-help">
                <div class="typecho-toolbar-editor-header">
                    <div class="typecho-toolbar-editor-heading">
                        <h2 id="typecho-toolbar-editor-title"><?php echo $escape($editLabel); ?></h2>
                        <p id="typecho-toolbar-editor-help"><?php echo $escape(_t('关闭后保留编辑状态；保存后点击“刷新预览”。')); ?></p>
                    </div>
                    <div class="typecho-toolbar-editor-actions">
                        <a href="<?php echo $escape($editUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo $escape(_t('新窗口打开')); ?></a>
                        <button type="button" data-typecho-toolbar-refresh><?php echo $escape(_t('刷新预览')); ?></button>
                        <button type="button" data-typecho-toolbar-close autofocus><?php echo $escape(_t('关闭')); ?></button>
                    </div>
                </div>
                <div class="typecho-toolbar-editor-body" data-typecho-toolbar-frame>
                    <p class="typecho-toolbar-editor-status" data-typecho-toolbar-status role="status" hidden><?php echo $escape(_t('正在加载后台编辑器…')); ?></p>
                </div>
            </dialog>
            <?php endif; ?>
        </div>
        <script src="<?php echo self::pluginAsset('toolbar.js'); ?>" defer></script>
        <?php
    }
}
