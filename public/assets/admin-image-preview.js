(() => {
  const input = document.querySelector('[data-image-input]');
  if (!input) return;
  const preview = document.querySelector('[data-image-preview]');
  const image = document.querySelector('[data-preview-image]');
  const error = document.querySelector('[data-image-error]');
  let version = 0;
  const restore = () => {
    if (image.dataset.original) image.src = image.dataset.original;
    else image.removeAttribute('src');
    preview.hidden = !image.dataset.original;
  };
  input.addEventListener('change', () => {
    // If two files are picked quickly, only show the preview for the last one.
    const current = ++version;
    error.textContent = '';
    input.setCustomValidity('');
    restore();
    const file = input.files[0];
    if (!file) return;
    const fail = () => {
      if (current !== version) return;
      error.textContent = input.dataset.error;
      input.setCustomValidity(input.dataset.error);
      restore();
    };
    if (
      !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) ||
      file.size > 5 * 1024 * 1024
    )
      return fail();
    const reader = new FileReader();
    reader.onerror = fail;
    reader.onload = () => {
      if (current !== version) return;
      const check = new Image();
      check.onerror = fail;
      check.onload = () => {
        if (current !== version) return;
        if (check.naturalWidth > 6000 || check.naturalHeight > 6000) return fail();
        image.src = reader.result;
        preview.hidden = false;
      };
      check.src = reader.result;
    };
    reader.readAsDataURL(file);
  });
})();
