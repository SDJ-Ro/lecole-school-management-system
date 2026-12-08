(function ()
{
  'use strict';

  // A new grade forgets the chosen class, which may not exist in it
  document.addEventListener('dropdown:change', (e) =>
  {
    const form = e.target.closest('.j-people-filters');
    if (!form) return;

    if (e.detail.id === 'j-people-grade' && form.elements.class) form.elements.class.value = '';
  });

  // Recoloured only after the server answers, since a refused change is put back.
  // A teacher who still has duties gets the handover pop-up instead.
  document.addEventListener('background:answer', (e) =>
  {
    const status = e.target.querySelector('.c-dropdown--status');
    if (!status) return;

    const on = window.getDropdownValue(status.id) === 'on';
    status.classList.toggle('c-dropdown--active', on);
    status.classList.toggle('c-dropdown--deactivated', !on);

    if (e.detail.handover) window.showInPopUp(e.detail.handover, 'j-teacher-handover');
  });
})();
