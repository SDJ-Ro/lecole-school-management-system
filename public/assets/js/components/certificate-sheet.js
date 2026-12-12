// CSS columns flow the text into A4 pages side by side. This file counts the pages and slides between them.
// Pages are counted again whenever the text can change size.
(function ()
{
  'use strict';

  const frame = document.querySelector('.j-certificate-pages');

  if (!frame) return;

  const strip = frame.querySelector('.j-certificate-strip');
  const nav   = frame.querySelector('.j-certificate-nav');
  let page    = 1;
  let pages   = 1;

  // One page is the text width plus the column gap. The gap is the sheet's two margins.
  function step()
  {
    return strip.clientWidth + parseFloat(getComputedStyle(strip).columnGap);
  }

  function show()
  {
    pages = Math.max(1, Math.round((strip.scrollWidth + parseFloat(getComputedStyle(strip).columnGap)) / step()));
    page  = Math.min(page, pages);

    strip.style.transform = `translateX(${-(page - 1) * step()}px)`;
    frame.querySelectorAll('.j-certificate-page-label').forEach(label => label.textContent = pages > 1 ? `Page ${page} of ${pages}` : '');
    frame.querySelector('.j-certificate-previous').disabled = page === 1;
    frame.querySelector('.j-certificate-next').disabled = page === pages;
    nav.hidden = pages === 1;
  }

  frame.querySelector('.j-certificate-previous').addEventListener('click', () =>
  {
    page--;
    show();
  });

  frame.querySelector('.j-certificate-next').addEventListener('click', () =>
  {
    page++;
    show();
  });

  window.addEventListener('resize', show);
  document.fonts.ready.then(show);
  strip.addEventListener('input', show);
  show();

  // Only changed sections are sent
  // Marking the form as changed makes leaving before Done ask first
  const editButton = document.querySelector('.j-certificate-edit');
  const wording    = document.getElementById('j-certificate-wording');

  frame.querySelectorAll('.j-certificate-editable').forEach(list => list.addEventListener('input', () =>
  {
    list.dataset.changed    = 'yes';
    wording.dataset.changed = 'yes';
  }));

  editButton?.addEventListener('click', () =>
  {
    const editing = editButton.getAttribute('aria-pressed') !== 'true';
    const changed = [...frame.querySelectorAll('.j-certificate-editable[data-changed]')];

    if (!editing && changed.length > 0)
    {
      changed.forEach((list) =>
      {
        wording.append(hidden('sections[]', list.dataset.section));
        [...list.querySelectorAll('li')].map(point => point.textContent.trim()).filter(Boolean)
          .forEach(point => wording.append(hidden(`${list.dataset.section}[]`, point)));
      });
      delete wording.dataset.changed;   // Calling submit() fires no submit event, so the unsaved mark is cleared by hand
      wording.submit();
      return;
    }

    editButton.setAttribute('aria-pressed', String(editing));
    editButton.querySelector('.j-certificate-edit-label').textContent = editing ? 'Done Editing' : 'Edit Wording';
    frame.querySelector('.j-certificate-sheet').classList.toggle('c-certificate--editing', editing);
    frame.querySelectorAll('.j-certificate-editable').forEach(list => list.contentEditable = String(editing));
    show();
  });

  function hidden(name, value)
  {
    const input = document.createElement('input');

    input.type  = 'hidden';
    input.name  = name;
    input.value = value;

    return input;
  }
})();
