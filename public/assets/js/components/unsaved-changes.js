// A form with data-warn-unsaved asks before leaving the page
// Any form in a pop-up asks before the pop-up closes
// Sending or resetting a form forgets its changes
(function ()
{
  'use strict';

  // element.form also covers fields linked to the form through their form attribute
  function watchedForm(element)
  {
    const form = element.form ?? element.closest('form');
    return form && (form.matches('[data-warn-unsaved]') || form.closest('dialog')) ? form : null;
  }

  function remember(element)
  {
    const form = watchedForm(element);

    if (form)
    {
      form.dataset.changed = 'yes';
    }
  }

  // Only forms on screen count, because an editor closed with Cancel is hidden again
  const unsaved = () => [...document.querySelectorAll('form[data-warn-unsaved][data-changed]')].some((form) => form.offsetParent !== null);

  document.addEventListener('input', (event) => remember(event.target));
  document.addEventListener('change', (event) => remember(event.target));
  // A dropdown counts only when the form sends it (it has a name) and the form isn't a filter
  document.addEventListener('dropdown:change', (event) =>
  {
    const field = event.target.querySelector('input[name]:not([name=""])');

    if (field && !field.form?.matches('[data-submit-on-change]'))
    {
      remember(field);
    }
  });
  document.addEventListener('click', (event) =>   // Adding or removing rows changes the form too
  {
    if (event.target.closest('[data-repeat-add], [data-repeat-remove]'))
    {
      remember(event.target);
    }
  }, true);
  document.addEventListener('submit', (event) => delete event.target.dataset.changed, true);
  document.addEventListener('reset', (event) => delete event.target.dataset.changed, true);

  document.addEventListener('click', (event) =>
  {
    const link = event.target.closest('a[href]');

    if (!link || link.target === '_blank' || !unsaved())
    {
      return;
    }

    event.preventDefault();
    window.askQuestion({
      title: 'Leave Without Saving?',
      text: "Your changes on this page aren't saved yet. If you leave now, they are lost.",
      button: 'Leave Without Saving',
      cancel: 'Keep Editing',
      icon: 'alertCircle',
      tone: 'warning',
      onConfirm: () =>
      {
        document.querySelectorAll('form[data-changed]').forEach((form) => delete form.dataset.changed);
        location.assign(link.href);
      }
    });
  });

  window.addEventListener('beforeunload', (event) =>
  {
    if (unsaved())
    {
      event.preventDefault();
    }
  });

  // pop-up:close covers the close buttons and the backdrop. Esc fires the browser's own cancel event.
  function askBeforeClosing(event)
  {
    const popUp = event.target;
    const form  = popUp instanceof HTMLDialogElement ? popUp.querySelector('form[data-changed]') : null;

    if (!form)
    {
      return;
    }

    event.preventDefault();
    window.askQuestion({
      title: 'Discard Changes?',
      text: "What you typed here isn't saved. If you close it now, it is lost.",
      button: 'Discard Changes',
      cancel: 'Keep Editing',
      icon: 'alertCircle',
      tone: 'warning',
      onConfirm: () =>
      {
        form.reset();
        popUp.close();
      }
    });
  }

  document.addEventListener('pop-up:close', askBeforeClosing);
  document.addEventListener('cancel', askBeforeClosing, true);   // The cancel event doesn't bubble, so catch it in the capture phase
})();
