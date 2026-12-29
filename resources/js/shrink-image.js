// Phone pictures weigh several megabytes: reduce them before upload to spare data and storage.
async function shrink(file, limit) {
    const picture = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const scale = Math.min(1, limit / Math.max(picture.width, picture.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(picture.width * scale);
    canvas.height = Math.round(picture.height * scale);
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(picture, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.85));
    if (!blob || blob.size >= file.size) return file;
    return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
}

// Runs before Livewire reads the field, then hands it the lighter file.
document.addEventListener('change', async (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.dataset.shrink || event.shrunk || !input.files[0]) return;
    event.stopImmediatePropagation();
    try {
        const file = await shrink(input.files[0], Number(input.dataset.shrink));
        const transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
    } catch {
        // An unreadable picture is sent as is: the server explains what is wrong.
    }
    const next = new Event('change', { bubbles: true });
    next.shrunk = true;
    input.dispatchEvent(next);
}, true);
