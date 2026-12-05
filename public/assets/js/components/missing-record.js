// The server checks the record type again
(function ()
{
  'use strict';

  const field = document.getElementById('j-missing-record-programme');

  if (!field) return;

  const types = JSON.parse(field.dataset.types);

  document.getElementById('j-missing-record').addEventListener('dropdown:change', (event) =>
  {
    if (event.target.id !== 'j-missing-record-type') return;

    field.hidden = !types.includes(event.detail.value);
  });
})();
