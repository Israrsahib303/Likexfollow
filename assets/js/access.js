(() => {
  document.querySelectorAll('input[type=password]').forEach(field => {
    const button = document.createElement('button');
    const icons = document.getElementById('il-eye-icons');
    button.type = 'button';
    button.className = 'il-eye';
    button.append(icons.content.cloneNode(true));
    const label = field.name === 'password_confirm' ? 'confirmation password' : 'password';
    button.setAttribute('aria-label', 'Show ' + label);
    button.setAttribute('aria-pressed', 'false');
    button.addEventListener('click', () => {
      const reveal = field.type === 'password';
      field.type = reveal ? 'text' : 'password';
      button.setAttribute('aria-pressed',String(reveal));
      button.setAttribute('aria-label',(reveal ? 'Hide ' : 'Show ') + label);
    });
    field.after(button);
  });
})();
