function bindPetFilters(list) {
    const search = list.querySelector('#pm-search');
    const shelter = list.querySelector('#pm-shelter');
    const tabs = list.querySelectorAll('[data-status]');
    const rows = list.querySelectorAll('tbody tr');
    let state = '';

    function filter() {
        const term = search.value.trim().toLowerCase();
        let count = 0;
        for (const row of rows) {
            row.hidden = (state && row.dataset.state !== state)
                || (shelter.value && row.dataset.shelter !== shelter.value)
                || !row.cells[0].textContent.toLowerCase().includes(term);
            if (!row.hidden) count++;
        }
        for (const tab of tabs) tab.setAttribute('aria-pressed', tab.dataset.status === state);
        list.querySelector('#pm-count').textContent = count + (count === 1 ? ' pet' : ' pets');
        list.querySelector('#pm-empty').hidden = count > 0;
    }
    for (const tab of tabs) tab.onclick = () => { state = tab.dataset.status; filter(); };
    search.oninput = shelter.onchange = filter;
    list.querySelector('#pm-empty button').onclick = () => {
        search.value = shelter.value = state = '';
        filter();
    };
    filter();
}

async function preparePhoto(file) {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 10 * 1024 * 1024)
        throw new Error('Choose a JPG, PNG or WebP file up to 10 MB.');
    const bitmap = await createImageBitmap(file);
    try {
        const scale = 1600 / Math.max(bitmap.width, bitmap.height);
        if (scale >= 1) return file;
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(bitmap.width * scale));
        canvas.height = Math.max(1, Math.round(bitmap.height * scale));
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', 0.87));
        if (!blob || blob.size > 10 * 1024 * 1024) throw new Error('Please choose a smaller photo.');
        return new File([blob], blob.type === 'image/webp' ? 'pet.webp' : 'pet.png', {type:blob.type});
    } finally {
        bitmap.close();
    }
}

function bindPhotoEditor(form) {
    const birth = document.getElementById('birth-date');
    const estimate = document.getElementById('estimate');
    function syncAge() {
        estimate.disabled = !!birth.value;
        estimate.placeholder = birth.value ? 'Calculated from birth date' : 'Optional estimate';
        if (birth.value) estimate.value = '';
    }
    birth.addEventListener('input', syncAge);
    syncAge();

    const input = form.elements.pet_photo;
    const link = form.elements.photo_url;
    const remove = form.elements.remove_photo;
    const preview = form.querySelector('.portrait');
    const drop = form.querySelector('.pm-drop');
    const reset = form.querySelector('#photo-reset');
    const note = form.querySelector('#photo-note');
    const save = form.querySelector('.pm-save button');
    const original = preview.getAttribute('src');
    const fallback = original.startsWith('https://') ? preview.dataset.art : original;
    let objectUrl;
    let version = 0;

    function clearSelection() {
        version++;
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        input.value = note.textContent = '';
        save.disabled = false;
        note.classList.remove('text-danger');
        preview.src = original;
        reset.hidden = false;
    }
    reset.onclick = () => {
        clearSelection();
        link.value = link.defaultValue;
        if (remove) remove.checked = false;
        reset.hidden = true;
    };
    if (remove) remove.onchange = () => {
        if (!remove.checked) return reset.click();
        clearSelection();
        link.value = '';
        preview.src = preview.dataset.art;
    };
    link.oninput = () => {
        clearSelection();
        if (remove) remove.checked = false;
        preview.src = fallback;
    };
    link.onchange = () => {
        if (link.value && link.validity.valid) preview.src = link.value;
    };
    preview.onerror = () => {
        if (preview.getAttribute('src') !== preview.dataset.art) {
            preview.src = preview.dataset.art;
            note.textContent = 'Preview unavailable. Showing the default illustration.';
        }
    };
    async function select(file) {
        if (!file) return reset.click();
        clearSelection();
        const ticket = version;
        if (remove) remove.checked = false;
        link.value = link.defaultValue;
        save.disabled = true;
        note.textContent = 'Preparing photo…';
        try {
            const photo = await preparePhoto(file);
            if (ticket !== version) return;
            const transfer = new DataTransfer();
            transfer.items.add(photo);
            input.files = transfer.files;
            link.value = '';
            objectUrl = URL.createObjectURL(photo);
            preview.src = objectUrl;
            note.textContent = file.name + ' · Ready to save';
        } catch (error) {
            if (ticket !== version) return;
            note.classList.add('text-danger');
            note.textContent = error.name === 'Error' ? error.message : 'Cannot read this photo. Choose another image.';
        } finally {
            if (ticket === version) save.disabled = false;
        }
    }
    input.onchange = () => select(input.files[0]);
    drop.ondragover = event => { event.preventDefault(); drop.classList.add('drag'); };
    drop.ondragleave = () => drop.classList.remove('drag');
    drop.ondrop = event => {
        event.preventDefault();
        drop.classList.remove('drag');
        select(event.dataTransfer.files[0]);
    };
    form.onsubmit = event => { if (save.disabled) event.preventDefault(); };
}

const petList = document.querySelector('.pm-list');
const petEditor = document.querySelector('.pm-editor');
if (petList) bindPetFilters(petList);
if (petEditor) bindPhotoEditor(petEditor);
