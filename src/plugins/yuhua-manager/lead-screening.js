(() => {
    const batch = document.querySelector('#yh-lead-batch');
    if (!batch) return;

    const buttons = [...batch.querySelectorAll('[data-yh-run]')];
    const progress = batch.querySelector('#yh-lead-progress');

    for (const button of buttons) {
        button.addEventListener('click', async () => {
            const rows = button.dataset.yhRun.split(',');
            buttons.forEach((control) => { control.disabled = true; });
            progress.hidden = false;
            let failures = 0;
            let completed = 0;

            try {
                for (const row of rows) {
                    progress.textContent = `正在处理第 ${completed + 1} / ${rows.length} 家候选公司。`;
                    const body = new URLSearchParams({
                        action: 'yh_lead_run_row', nonce: batch.dataset.nonce, batch: batch.dataset.id, row,
                    });
                    const response = await fetch(batch.dataset.endpoint, {method: 'POST', body, credentials: 'same-origin'});
                    const result = await response.json();
                    if (!result.success) throw new Error(result.data?.message || '批次暂时无法继续。');
                    if (result.data.state === 'failed') failures++;
                    completed++;
                }
                progress.textContent = failures ? `已处理 ${completed} 家，其中 ${failures} 家失败。正在刷新结果。` : `已处理 ${completed} 家。正在刷新结果。`;
                window.location.assign(batch.dataset.return);
            } catch (error) {
                progress.textContent = `已处理 ${completed} 家。${error.message} 刷新页面后可继续。`;
                buttons.forEach((control) => { control.disabled = false; });
            }
        });
    }
    if (batch.dataset.autoRun === '1') {
        window.history.replaceState(null, '', batch.dataset.return);
        batch.querySelector('#yh-lead-run-pending')?.click();
    }
})();
