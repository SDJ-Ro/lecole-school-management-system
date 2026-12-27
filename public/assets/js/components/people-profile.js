// Profiles are fetched on View, so nobody's details sit in the page
// Closing the pop-up after a save reloads the page, so the table shows the new details
(function ()
{
  'use strict';

  const popUp = document.getElementById('j-person-profile');
  const content = document.getElementById('j-person-profile-content');

  if (!popUp) return;

  let shown = '';      // The profile as the server last drew it, used by Cancel
  let saved = false;

  // The server already escaped this HTML
  // The content:added event starts the scripts inside it
  function fill(box, html)
  {
    box.innerHTML = html;
    document.dispatchEvent(new CustomEvent('content:added', { detail: box }));
  }

  function showInPopUp(url, popUpId, editing = false)
  {
    fetch(url, { headers: { Accept: 'application/json' } })
      .then((response) => response.json())
      .then((answer) =>
      {
        if (!answer.ok)
        {
          window.showFeedbackBanner(answer.message, 'error');
          return;
        }

        if (popUpId === popUp.id)
        {
          shown = answer.html;
          content.dataset.editing = String(editing);
        }

        fill(document.getElementById(`${popUpId}-content`), answer.html);
        window.openPopUp(popUpId);
      })
      .catch(() => window.location.reload());   // Not JSON usually means signed out, so reload to show the sign-in page
  }

  function openTab(name)
  {
    content.querySelectorAll('.j-person-tab').forEach((tab) => tab.setAttribute('aria-selected', String(tab.dataset.panel === name)));
    content.querySelectorAll('.c-person__panel').forEach((panel) => panel.toggleAttribute('hidden', panel.dataset.panel !== name));
  }

  document.addEventListener('click', (event) =>
  {
    const view = event.target.closest('.j-person-view');
    const tab = event.target.closest('.j-person-tab');

    if (view)
    {
      showInPopUp(view.dataset.url, popUp.id, view.hasAttribute('data-edit'));
    }

    if (tab)
    {
      openTab(tab.dataset.panel);
    }

    if (event.target.closest('.j-person-edit'))
    {
      content.dataset.editing = 'true';
      openTab('information');
    }

    if (event.target.closest('.j-person-cancel'))
    {
      content.dataset.editing = 'false';
      fill(content, shown);
    }
  });

  document.addEventListener('submit', (event) =>
  {
    const form = event.target;

    if (!form.matches('#j-person-form')) return;   // Not form.id, because the form's field named id hides that property

    event.preventDefault();
    fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } })
      .then((response) => response.json())
      .then((answer) =>
      {
        window.showFeedbackBanner(answer.message, answer.ok ? 'success' : 'error');
        if (!answer.ok) return;

        saved = true;
        shown = answer.html;
        content.dataset.editing = 'false';
        fill(content, answer.html);
      })
      .catch(() => window.location.reload());
  });

  popUp.addEventListener('close', () =>
  {
    if (saved) window.location.reload();
  });

  window.showInPopUp = showInPopUp;
})();
