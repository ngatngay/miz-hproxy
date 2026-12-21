(() => {
  'use strict';

  const domainForm = document.getElementById('domain-form');

  if (domainForm) {
    const { type, domains, listen, to } = domainForm.elements;
    const updateFields = () => {
      const stream = type.value === 'stream';
      domains.disabled = stream;
      domains.required = !stream;
      listen.disabled = !stream;
      listen.required = stream;
      to.placeholder = type.selectedOptions[0].dataset.example;

      domainForm.querySelectorAll('[data-http], [data-tcp], [data-for]').forEach((field) => {
        field.hidden = field.dataset.for
          ? field.dataset.for !== type.value
          : field.hasAttribute('data-tcp') !== stream;
      });
    };

    type.addEventListener('change', updateFields);
    updateFields();
  }

  const log = document.getElementById('queue-log');

  if (log) {
    const load = async () => {
      const response = await fetch('log.php', { method: 'POST' });
      const content = await response.text();

      if (log.textContent !== content) {
        log.textContent = content;
      }
    };

    load();
    window.setInterval(load, 5000);
  }
})();
