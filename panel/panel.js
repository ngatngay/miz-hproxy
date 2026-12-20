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
  const status = document.getElementById('queue-status');

  if (log && status) {
    status.hidden = false;

    const load = async () => {
      try {
        const response = await fetch('task.php', { method: 'POST' });
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }

        log.textContent = (await response.text()) || 'Chưa có log.';
        log.scrollTop = log.scrollHeight;
        status.textContent = 'Cập nhật: ' + new Date().toLocaleTimeString('vi-VN');
      } catch (error) {
        status.textContent = 'Lỗi: ' + error.message;
      }
    };

    load();
    window.setInterval(load, 5000);
  }
})();
