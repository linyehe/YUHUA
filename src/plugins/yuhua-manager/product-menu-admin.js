(() => {
    const form = document.querySelector('#yh-product-menu-form');
    if (!form) return;
    const groups = form.querySelector('[data-yh-group-list]');

    function refreshOrder() {
        [...groups.children].forEach((group, index) => {
            const prefix = `yh_product_menu[groups][${index}]`;
            group.querySelector('[data-yh-group-number]').textContent = index + 1;
            for (const field of group.querySelectorAll('[data-yh-group-fields] input')) {
                field.name = `${prefix}[${field.dataset.yhField}]`;
            }
            const items = group.querySelector('[data-yh-item-list]');
            [...items.children].forEach((item, position) => {
                for (const field of item.querySelectorAll('input')) {
                    field.name = `${prefix}[items][${position}][${field.dataset.yhField}]`;
                }
            });
        });
        for (const button of form.querySelectorAll('[data-yh-menu-action]')) {
            const row = button.closest('[data-yh-item], [data-yh-group]');
            const action = button.dataset.yhMenuAction;
            button.disabled = (action === 'up' && !row.previousElementSibling)
                || (action === 'down' && !row.nextElementSibling);
        }
    }

    form.addEventListener('click', event => {
        const button = event.target.closest('[data-yh-menu-action]');
        if (!button) return;
        const action = button.dataset.yhMenuAction;
        const row = button.closest('[data-yh-item], [data-yh-group]');
        if (action === 'add-group' || action === 'add-item') {
            const group = action === 'add-group';
            const template = document.querySelector(group ? '#yh-menu-group-template' : '#yh-menu-item-template');
            const entry = template.content.firstElementChild.cloneNode(true);
            const list = group ? groups : row.querySelector('[data-yh-item-list]');
            list.append(entry);
            entry.querySelector('input').focus();
        } else if (action === 'remove') {
            const neighbor = row.nextElementSibling || row.previousElementSibling;
            const add = row.matches('[data-yh-group]')
                ? form.querySelector('[data-yh-menu-action="add-group"]')
                : row.closest('[data-yh-group]').querySelector('[data-yh-menu-action="add-item"]');
            row.remove();
            (neighbor?.querySelector('input') || add).focus();
        } else {
            if (action === 'up') row.previousElementSibling.before(row);
            if (action === 'down') row.nextElementSibling.after(row);
            row.querySelector('input').focus();
        }
        refreshOrder();
    });
    refreshOrder();
})();
