(() => {
  function initialize() {
    const editors = document.querySelectorAll('.account-editor');

    editors.forEach(editor => {
        const cancel = editor.querySelector('[data-profile-cancel]');
        if (!cancel) return;
        cancel.hidden = false;
        cancel.addEventListener('click', () => {
            const form = editor.querySelector('form');
            form.reset();
            form.querySelectorAll('[data-toggle-password]').forEach(button => {
                button.parentElement.querySelector('input').type = 'password';
                button.setAttribute('aria-label', 'Şifreyi göster');
            });
            editor.open = false;
            editor.querySelector('summary').focus();
        });
    });
  }
  initialize();
  document.addEventListener('customer:navigated', initialize);
})();