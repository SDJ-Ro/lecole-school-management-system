// The page has one class editor and one stage editor, moved next to whatever is being edited
// After a refused save, data-reopen opens the editor again with what was typed
(function ()
{
  'use strict';

  const classEditor = document.getElementById('j-class-editor');
  const teacherPicker = 'j-class-editor-teacher';

  // data holds the class's id, grade, prefix, section, capacity and teacher
  function openClassEditor(data)
  {
    const row = data.id ? document.getElementById(`class-${data.id}`) : null;

    row ? row.after(classEditor) : document.querySelector(`#grade-${data.grade_id} .c-grade-card__classes`).append(classEditor);

    classEditor.elements.id.value = data.id ?? '';
    classEditor.elements.grade_id.value = data.grade_id;
    classEditor.elements.section.value = data.section ?? '';
    classEditor.elements.capacity.value = data.capacity ?? '';
    classEditor.querySelector('.j-class-editor-prefix').textContent = data.prefix ?? '';

    // A teacher who already has a class is greyed out, except this class's own teacher
    document.querySelectorAll(`#${teacherPicker} .c-dropdown__option`).forEach(option =>
    {
      option.disabled = option.dataset.busy === 'true' && option.dataset.value !== String(data.teacher ?? '');
    });
    window.setDropdownValue(teacherPicker, data.teacher ?? '');

    classEditor.hidden = false;
    classEditor.elements.section.focus();
  }

  const stageEditor = document.getElementById('j-stage-editor');
  const chips = stageEditor.querySelector('.j-stage-chips');
  const newSubject = stageEditor.querySelector('.j-stage-new-subject');
  let hiddenCard = null;   // The stage card that is hidden while its editor is open
  let assigned = [];       // The stage's subject teachers, as pairs of grade number and subject id
  let confirmed = false;   // The user agreed to lose some of them

  // Keeps "To" from going below "From", the same as grade_range() in PHP
  function showRange()
  {
    const label = stageEditor.querySelector('.j-stage-range');
    const names = JSON.parse(label.dataset.names);
    const first = Number(window.getDropdownValue('j-stage-first_grade'));
    let last = Number(window.getDropdownValue('j-stage-last_grade'));

    if (last < first)
    {
      window.setDropdownValue('j-stage-last_grade', first);
      last = first;
    }

    const name = (number) => names[number] ?? `${label.dataset.grade} ${number}`;

    if (first === last) label.textContent = name(first);
    else if (names[first] || names[last]) label.textContent = `${name(first)} – ${name(last)}`;
    else label.textContent = `${label.dataset.grades} ${first}–${last}`;
  }

  // The size is in characters
  function fitChip(nameBox)
  {
    nameBox.size = Math.max(nameBox.value.length, 1);
  }

  // A new subject has an empty id. A renamed subject keeps its id, so its teachers and marks stay.
  function addChip(name, id = '')
  {
    const taken = [...chips.querySelectorAll('.j-stage-chip-name')].some(box => box.value.toLowerCase() === name.toLowerCase());
    if (name === '' || taken) return;

    const chip = document.getElementById('j-stage-chip').content.firstElementChild.cloneNode(true);
    const nameBox = chip.querySelector('.j-stage-chip-name');

    chip.querySelector('input[type="hidden"]').value = id;
    nameBox.value = name;
    fitChip(nameBox);
    chips.append(chip);
  }

  function closeStageEditor()
  {
    stageEditor.hidden = true;
    if (hiddenCard) hiddenCard.hidden = false;
    hiddenCard = null;
  }

  // data holds the stage's grades, description, subjects and teachers. It is empty for a new stage.
  function openStageEditor(data)
  {
    closeStageEditor();
    hiddenCard = data.id ? document.getElementById(`stage-${data.id}`) : null;

    if (hiddenCard)
    {
      hiddenCard.before(stageEditor);
      hiddenCard.hidden = true;
    }
    else
    {
      stageEditor.parentElement.append(stageEditor);
    }

    stageEditor.elements.id.value = data.id ?? '';
    stageEditor.elements.description.value = data.description ?? '';
    const lowest = stageEditor.querySelector('#j-stage-first_grade .c-dropdown__option').dataset.value;
    window.setDropdownValue('j-stage-first_grade', data.first_grade || lowest);
    window.setDropdownValue('j-stage-last_grade', data.last_grade || lowest);
    showRange();

    chips.replaceChildren();
    (data.subjects ?? []).forEach(subject => addChip(subject.name, subject.id ?? ''));
    newSubject.value = '';
    assigned = data.assigned ?? [];
    confirmed = false;

    stageEditor.hidden = false;
    stageEditor.scrollIntoView({ block: 'nearest' });
  }

  function addTypedSubject()
  {
    addChip(newSubject.value.trim());
    newSubject.value = '';
    newSubject.focus();
  }

  newSubject.addEventListener('keydown', (e) =>
  {
    if (e.key !== 'Enter') return;
    e.preventDefault();   // Enter adds the subject instead of sending the form
    addTypedSubject();
  });

  stageEditor.addEventListener('dropdown:change', showRange);
  chips.addEventListener('input', (e) => fitChip(e.target));
  chips.addEventListener('keydown', (e) =>
  {
    if (e.key !== 'Enter') return;
    e.preventDefault();   // Enter in a chip finishes the rename instead of saving the form
    e.target.blur();
  });

  // Ask first when saving would remove some subject teachers
  stageEditor.addEventListener('submit', (e) =>
  {
    const first = Number(window.getDropdownValue('j-stage-first_grade'));
    const last = Number(window.getDropdownValue('j-stage-last_grade'));
    const kept = [...chips.querySelectorAll('input[type="hidden"]')].map(input => input.value).filter(Boolean);
    const lost = assigned.filter(([grade, subject]) => grade < first || grade > last || !kept.includes(String(subject))).length;

    if (lost === 0 || confirmed) return;

    e.preventDefault();
    window.askQuestion({
      title: stageEditor.dataset.shrinkTitle,
      text: lost === 1 ? stageEditor.dataset.shrinkOne : lost + stageEditor.dataset.shrinkMany,
      button: 'Save Anyway',
      icon: 'alertTriangle',
      tone: 'warning',
      onConfirm: () =>
      {
        confirmed = true;
        stageEditor.requestSubmit();
      },
    });
  });

  function hideWorkload()
  {
    document.querySelectorAll('.c-teacher-workload').forEach(card => card.hidden = true);
  }

  // Place it beside the open menu, on the side with more room
  function showWorkload(option)
  {
    const card = document.getElementById(`j-workload-${option.dataset.value}`);
    hideWorkload();
    if (!card) return;

    const menu = option.closest('.c-dropdown__menu').getBoundingClientRect();
    card.hidden = false;

    const width = card.offsetWidth;
    const left = menu.right + 8 + width <= window.innerWidth ? menu.right + 8 : menu.left - 8 - width;
    const top = Math.min(option.getBoundingClientRect().top, window.innerHeight - card.offsetHeight - 8);

    card.style.left = `${Math.max(left, 8)}px`;
    card.style.top = `${Math.max(top, 8)}px`;
  }

  document.addEventListener('mouseover', (e) =>
  {
    const option = e.target.closest('.c-dropdown--teacher .c-dropdown__option');
    option && option.dataset.value !== '' ? showWorkload(option) : hideWorkload();
  });

  document.addEventListener('click', (e) =>
  {
    const classButton = e.target.closest('.j-class-edit, .j-class-add');
    const stageButton = e.target.closest('.j-stage-edit, [data-stage-add]');

    if (classButton)
    {
      e.preventDefault();   // The button sits inside the row's summary, so stop it opening the row too
      openClassEditor(JSON.parse(classButton.dataset.class));
    }
    else if (stageButton)
    {
      openStageEditor(stageButton.dataset.stage ? JSON.parse(stageButton.dataset.stage) : {});
    }
    else if (e.target.closest('.j-class-editor-cancel'))
    {
      classEditor.hidden = true;
    }
    else if (e.target.closest('.j-stage-editor-cancel'))
    {
      closeStageEditor();
    }
    else if (e.target.closest('.j-stage-add-subject'))
    {
      addTypedSubject();
    }
    else if (e.target.closest('.j-stage-remove-subject'))
    {
      e.target.closest('.c-curriculum-card__chip').remove();
    }
  });

  // Remember which options the server greyed out, since openClassEditor turns one back on
  document.querySelectorAll(`#${teacherPicker} .c-dropdown__option`).forEach(option =>
  {
    option.dataset.busy = String(option.disabled);
  });

  if (classEditor.dataset.reopen) openClassEditor(JSON.parse(classEditor.dataset.reopen));
  if (stageEditor.dataset.reopen) openStageEditor(JSON.parse(stageEditor.dataset.reopen));
})();
