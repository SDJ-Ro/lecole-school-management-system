(function ()
{
  'use strict';

  const page = document.getElementById('j-term-marks');

  if (!page) return;

  let open = null;

  // reset() drops whatever was typed and not submitted
  function close()
  {
    if (!open) return;

    const button = document.querySelector(`.j-marks-open[data-panel="${open.id}"]`);

    open.querySelector('.j-marks-form').reset();
    open.hidden = true;
    button.setAttribute('aria-expanded', 'false');
    button.closest('.j-student-card').classList.remove('c-student-card--editing');
    page.classList.remove('l-term-marks--open');
    open = null;
  }

  function show(button)
  {
    close();

    open = document.getElementById(button.dataset.panel);
    window.setDropdownValue(`${open.id}-subject`, 'all');
    open.querySelectorAll('.j-marks-row').forEach((row) => row.toggleAttribute('hidden', false));
    open.hidden = false;
    button.setAttribute('aria-expanded', 'true');
    button.closest('.j-student-card').classList.add('c-student-card--editing');
    page.classList.add('l-term-marks--open');

    // On a narrow screen the panel is under the cards
    if (window.innerWidth <= 960)
    {
      open.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  }

  page.addEventListener('click', (event) =>
  {
    const opener = event.target.closest('.j-marks-open');

    if (opener)
    {
      show(opener);
    }
    else if (event.target.closest('.j-marks-close'))
    {
      close();
    }
  });

  // Uses the capture phase, so an open dropdown menu is seen first. Then Esc only closes the menu.
  document.addEventListener('keydown', (event) =>
  {
    if (event.key === 'Escape' && !document.querySelector('.c-dropdown.c-is-open')) close();
  }, true);

  page.addEventListener('dropdown:change', (event) =>
  {
    if (!open || event.detail.id !== `${open.id}-subject`) return;

    open.querySelectorAll('.j-marks-row').forEach((row) => row.toggleAttribute('hidden', event.detail.value !== 'all' && row.dataset.subject !== event.detail.value));
  });

  page.addEventListener('submit', (event) =>
  {
    const form = event.target;

    if (!form.matches('.j-marks-form')) return;   // The filter and the publish button send normal forms

    event.preventDefault();
    fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } })
      .then((response) => response.json())
      .then((answer) =>
      {
        window.showFeedbackBanner(answer.message, answer.ok ? 'success' : 'error');
        if (!answer.ok) return;

        // Saved values become what reset() goes back to
        for (const field of form.querySelectorAll('input, textarea'))
        {
          field.defaultValue = field.value;
        }

        document.getElementById('j-marks-complete')?.replaceChildren(String(answer.complete));
      })
      .catch(() => window.location.reload());
  });
})();
