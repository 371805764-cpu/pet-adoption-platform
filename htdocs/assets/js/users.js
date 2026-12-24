const directory = document.querySelector('.um');
const search = directory.querySelector('input[type=search]');
const role = directory.querySelector('select');
const tabs = directory.querySelectorAll('[data-filter]');
const rows = directory.querySelectorAll('tbody tr');
const empty = directory.querySelector('.um-empty');
let statusFilter = 'all';

function filterUsers() {
    const term = search.value.trim().toLowerCase();
    let count = 0;
    for (const row of rows) {
        const name = row.querySelector('.um-name div').textContent;
        const email = row.cells[1].textContent;
        row.hidden = (statusFilter !== 'all' && row.dataset.status !== statusFilter)
            || (role.value && role.value !== row.dataset.role)
            || !(name + ' ' + email).toLowerCase().includes(term);
        if (!row.hidden) count++;
    }
    for (const tab of tabs) tab.setAttribute('aria-pressed', tab.dataset.filter === statusFilter);
    directory.querySelector('[role=status]').textContent = count + (count === 1 ? ' account' : ' accounts');
    empty.hidden = count > 0;
}
for (const tab of tabs) {
    tab.onclick = () => {
        statusFilter = tab.dataset.filter;
        filterUsers();
    };
}
search.oninput = role.onchange = filterUsers;
empty.querySelector('button').onclick = () => {
    role.value = search.value = '';
    statusFilter = 'all';
    filterUsers();
};
filterUsers();

const dialog = directory.querySelector('dialog');
const form = dialog.querySelector('form');
const confirmAction = form.querySelector('[type=submit]');
form.querySelector('button[type=button]').onclick = () => dialog.close();
for (const button of directory.querySelectorAll('[data-action]')) {
    button.onclick = () => {
        const {action, user, id} = button.dataset;
        const freeze = action === 'freeze';
        form.reset();
        form.elements.user_id.value = id;
        form.elements.account_action.value = action;
        form.elements.reason.disabled = !freeze;
        form.querySelector('label').hidden = !freeze;
        form.querySelector('h2').textContent = button.textContent + ' @' + user + '?';
        form.querySelector('p').textContent = freeze
            ? 'This user will no longer be able to submit adoption applications.'
            : 'This user will be able to submit adoption applications again.';
        confirmAction.textContent = button.textContent + ' account';
        confirmAction.dataset.action = action;
        dialog.showModal();
    };
}
