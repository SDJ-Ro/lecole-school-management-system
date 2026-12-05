// Listens on the document, so a timeline that arrives later in a pop-up works too
(function ()
{
  'use strict';

  document.addEventListener('click', (event) =>
  {
    const button = event.target.closest('.j-timeline-filter');

    if (!button) return;

    const timeline = button.closest('.j-timeline');
    const group = button.dataset.group;
    let shown = 0;

    timeline.querySelectorAll('.j-timeline-filter').forEach((filter) => filter.setAttribute('aria-pressed', String(filter === button)));

    timeline.querySelectorAll('.c-timeline__item').forEach((item) =>
    {
      item.hidden = group !== 'all' && item.dataset.group !== group;
      shown += item.hidden ? 0 : 1;
    });

    timeline.querySelector('.j-timeline-empty').hidden = shown > 0;
  });
})();
