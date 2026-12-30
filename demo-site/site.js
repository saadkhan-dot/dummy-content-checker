document.querySelectorAll('form').forEach(function (form) {
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var note = form.querySelector('[role=status]') || form.appendChild(document.createElement('p'));
    note.setAttribute('role', 'status');
    note.textContent = 'This is a test form. Nothing was sent.';
  });
});
