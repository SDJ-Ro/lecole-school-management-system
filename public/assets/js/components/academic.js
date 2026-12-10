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
