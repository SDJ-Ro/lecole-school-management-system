// Dates come from PHP, so they match the server and today is the school's day, not the computer's clock
(function ()
{
  'use strict';

  const school = JSON.parse(document.getElementById('j-school-dates').textContent);

  // Uses the same format letters as date() in PHP
  function formatSchoolDate(iso, style)
  {
    const [year, month, day] = iso.split('-').map(Number);
    const weekday = school.weekdays[(new Date(year, month - 1, day).getDay() + 6) % 7];   // The list starts on Monday, but getDay() starts on Sunday
    const monthName = school.months[month - 1];
    const parts = {
      d: String(day).padStart(2, '0'), j: day, l: weekday, D: weekday.slice(0, 3),
      m: String(month).padStart(2, '0'), n: month, F: monthName, M: monthName.slice(0, 3),
      Y: year, y: String(year).slice(2)
    };

    return school.formats[style].replace(/[djlDmnFMYy]/g, (letter) => parts[letter]);
  }

  window.schoolToday = school.today;
  window.formatSchoolDate = formatSchoolDate;
})();
