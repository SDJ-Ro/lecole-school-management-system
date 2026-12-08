// Cancel puts the form back to the saved values
// After a refused save, the server draws the page already in edit mode
(function ()
{
  'use strict';

  const page   = document.querySelector('.j-edit-page');
  const button = document.querySelector('.j-edit-toggle');
  const form   = document.querySelector('.j-edit-form');

  if (!page || !button || !form) return;

  const setEditing = (on) =>
  {
    page.dataset.editing = String(on);
    button.setAttribute('aria-pressed', String(on));
    button.querySelector('span').textContent = on ? 'Cancel' : button.dataset.editLabel;
  };

  button.addEventListener('click', () =>
  {
    if (page.dataset.editing === 'true')
    {
      form.reset();   // The reset event below stops editing
    }
    else
    {
      setEditing(true);
    }
  });

  form.addEventListener('reset', () => setEditing(false));
})();
