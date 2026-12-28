(() => {
    const manager = document.querySelector('#yh-mcp-key-manager');
    if (!manager) return;

    const status = manager.querySelector('[data-yh-mcp-copy-status]');
    const buttons = [...manager.querySelectorAll('[data-yh-mcp-copy]:enabled')];

    async function clipboardText(mode) {
        const response = await fetch(manager.dataset.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            body: new URLSearchParams({
                action: 'yh_mcp_copy_key',
                nonce: manager.dataset.nonce,
                mode,
            }),
        });
        const result = await response.json();
        if (!response.ok || !result.success || typeof result.data?.text !== 'string') {
            throw new Error(result.data?.message || '复制失败，请刷新后重试。');
        }
        return result.data.text;
    }

    for (const button of buttons) {
        button.addEventListener('click', async () => {
            if (!navigator.clipboard) {
                status.textContent = '当前浏览器无法写入剪贴板，请在 HTTPS 后台页面尝试。';
                return;
            }
            buttons.forEach((item) => { item.disabled = true; });
            status.textContent = '正在复制…';
            const mode = button.dataset.yhMcpCopy;
            try {
                if (window.ClipboardItem && navigator.clipboard.write) {
                    const text = clipboardText(mode).then((value) => new Blob([value], { type: 'text/plain' }));
                    const copy = navigator.clipboard.write([new ClipboardItem({ 'text/plain': text })]);
                    await Promise.all([text, copy]);
                } else {
                    await navigator.clipboard.writeText(await clipboardText(mode));
                }
                status.textContent = mode === 'key' ? '密钥已复制。' : '接入指令已复制。';
            } catch (error) {
                status.textContent = error instanceof Error && error.name === 'Error'
                    ? error.message : '无法写入剪贴板，请检查当前页面的剪贴板权限。';
            } finally {
                buttons.forEach((item) => { item.disabled = false; });
            }
        });
    }
})();
