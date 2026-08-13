/**
 * Voting page behaviour:
 *  - keeps the "Submit Vote" button disabled until all 5 positions
 *    have a selection
 *  - on submit, builds a read-only review modal instead of posting
 *    immediately (requirement: confirmation before submission)
 *  - only the "Confirm Vote" button inside the modal actually
 *    submits the form, and it disables itself immediately to guard
 *    against double-clicks (the server is still the real guard)
 */
(function () {
  var form = document.getElementById('vote-form');
  if (!form) return;

  var submitBtn = document.getElementById('submit-vote-btn');
  var backdrop = document.getElementById('confirm-backdrop');
  var reviewBody = document.getElementById('review-body');
  var confirmBtn = document.getElementById('confirm-vote-btn');
  var goBackBtn = document.getElementById('go-back-btn');

  var positions = Array.prototype.slice.call(form.querySelectorAll('[data-position]'));

  function selectedFor(block) {
    var input = block.querySelector('input[type="radio"]:checked');
    return input ? input.dataset.label : null;
  }

  function allSelected() {
    return positions.every(function (block) { return !!selectedFor(block); });
  }

  function refreshButtonState() {
    submitBtn.disabled = !allSelected();
  }

  positions.forEach(function (block) {
    block.addEventListener('change', refreshButtonState);
  });
  refreshButtonState();

  submitBtn.addEventListener('click', function (evt) {
    evt.preventDefault();
    if (!allSelected()) return;

    reviewBody.innerHTML = '';
    positions.forEach(function (block) {
      var row = document.createElement('div');
      row.className = 'review-row';
      var label = document.createElement('span');
      label.className = 'rlabel';
      label.textContent = block.dataset.positionLabel;
      var val = document.createElement('span');
      val.className = 'rval';
      val.textContent = selectedFor(block);
      row.appendChild(label);
      row.appendChild(val);
      reviewBody.appendChild(row);
    });

    backdrop.classList.add('open');
    confirmBtn.disabled = false;
  });

  goBackBtn.addEventListener('click', function () {
    backdrop.classList.remove('open');
  });

  backdrop.addEventListener('click', function (evt) {
    if (evt.target === backdrop) backdrop.classList.remove('open');
  });

  confirmBtn.addEventListener('click', function () {
    // Disable immediately so a double-click can't fire two submits.
    confirmBtn.disabled = true;
    confirmBtn.textContent = 'Submitting…';
    submitBtn.disabled = true;
    form.submit();
  });
})();
