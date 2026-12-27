(function ()
{
  'use strict';

  const grid   = document.getElementById('j-student-cards');
  const search = document.getElementById('j-student-search');

  if (!grid || !search) return;

  const empty = document.getElementById('j-student-cards-empty');
  let from    = 'all';

  const filter = () =>
  {
    const words = search.value.trim().toLowerCase();
    let shown   = 0;

    grid.querySelectorAll('.j-student-card').forEach((card) =>
    {
      const fits = (from === 'all' || card.dataset.from === from)
        && `${card.dataset.name} ${card.dataset.code}`.toLowerCase().includes(words);

      card.hidden = !fits;
      shown += fits ? 1 : 0;
    });

    if (empty)
    {
      grid.hidden  = shown === 0;
      empty.hidden = shown > 0;
    }
  };

  search.addEventListener('input', filter);

  // Filtering is in the browser, so Enter must not reload the page
  search.form?.addEventListener('submit', (event) => event.preventDefault());

  document.addEventListener('dropdown:change', (event) =>
  {
    if (event.target.id !== 'j-student-from') return;

    from = event.detail.value;
    filter();
  });
})();
