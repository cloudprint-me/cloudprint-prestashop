document.addEventListener('click', event => {
    const button = event.target.closest('#order_grid_bulk_action_cloudprint');
    if (!button) return;
    const orders = document.querySelectorAll('#order_grid .js-bulk-action-checkbox:checked');
    if (!orders.length) return;
    const form = document.createElement('form');
    form.method = 'post';
    form.action = button.dataset.url;
    const add = (name, value) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.append(input);
    };
    add('cp_op', 'batch');
    add('cp_csrf', button.dataset.csrf);
    orders.forEach(box => add('orders[]', box.value));
    document.body.append(form);
    form.submit();
});
