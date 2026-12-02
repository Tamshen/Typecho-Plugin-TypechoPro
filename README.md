# TypechoPro

适用于 Typecho 1.3 的增强插件。前台编辑工具栏与 SVG 验证码在同一个后台管理，各自独立启停。安装后两个模块默认关闭。

## 安装与设置

把发行包解压到 `usr/plugins/TypechoPro/`（目录名区分大小写），在「控制台 → 插件」启用 **TypechoPro**，然后进入「设置」。勾选要使用的功能，点击「保存设置」后生效。

- **前台编辑工具栏**：登录后显示后台、撰写、编辑当前内容、账户与退出入口；访客不加载工具栏。编辑权限和保存由 Typecho 原生后台处理。
- **SVG 验证码**：分别选择后台登录或文章评论，支持字母数字、数学题或两者混合。题目在本机生成，验证需要 Cookie、JavaScript 及可写 PHP Session，不需要 GD 或外部服务。

开启登录验证码后，请保留当前登录窗口，在另一浏览器窗口确认可以登录。若需从服务器终端恢复，只关闭验证码，不影响工具栏：

```sh
php usr/plugins/TypechoPro/code/disable.php /absolute/path/to/typecho
```

插件不迁移其他插件的设置或注册项。登录路由被占用时，先由管理员解除冲突，再开启登录验证。

## 主题接入

主题只需在 `<head>` 调用 `$this->header()`，在 `</body>` 前调用 `$this->footer()`。工具栏默认按可用宽度铺开、留在文档流，不挤占其他主题的固定导航；没有 JavaScript 时保留原生编辑链接。

需要固定工具栏的主题可在根元素设置 `--typecho-toolbar-placement: fixed`，用 `var(--typecho-toolbar-offset, 0px)` 计算自身导航和滚动位置。插件自行预留工具栏高度；关闭模块后无顶部占位。主题也可监听 `typecho-toolbar:before-open`、`typecho-toolbar:open` 和 `typecho-toolbar:close` 协调菜单和平滑滚动。

评论验证码依赖主题的前台 Hook 及标准评论表单。开启后请用访客实际验证评论表单、验证码和提交；带工具栏的页面与登录验证码页面不应被共享缓存。

## 更新与发布

「版本与更新」从 GitHub 正式 Release 直链读取同一标签下的 `update.json`，不调用 GitHub REST API。管理员确认后先校验 SHA-256，在公开目录外暂存和解压，再备份并替换插件目录。下载或解压失败不会改动当前版本；不会改写数据库中的设置。

Git 工作区、只读目录、独立挂载或缺少可用 PHP ZipArchive 的安装只能检查，不能在线覆盖。缺少校验清单的版本只能手动安装。

`dev` 和 PR 自动构建和测试；`main` 的新稳定版本自动发版，包含 `TypechoPro-<版本>.zip` 和 `update.json`。发行前同步修改 `@version` 和资源版本；安装包不含开发测试、文档素材或本机配置。

```sh
php code/tests/captcha.php
php code/tests/update.php /path/to/typecho
```
