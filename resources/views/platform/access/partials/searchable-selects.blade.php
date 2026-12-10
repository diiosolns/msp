{{-- Self-contained searchable Tabler dropdowns; native <select> remains the submitted control.
     No CDN, npm package, or additional Laravel route is required. --}}
<style>
  .pa-select { position: relative; min-width: 0; }
  .pa-select .pa-select-search { padding-right: 2.25rem; }
  .pa-select .pa-select-chevron { position: absolute; right: .75rem; top: .6rem; pointer-events: none; color: var(--tblr-secondary, #667382); }
  .pa-select-options { position: absolute; z-index: 1100; top: calc(100% + 2px); left: 0; right: 0;
    max-height: 260px; overflow: auto; background: var(--tblr-bg-surface, #fff);
    color: var(--tblr-body-color, #182433); border: 1px solid var(--tblr-border-color, #dce1e7);
    border-radius: var(--tblr-border-radius, .375rem); box-shadow: 0 .25rem .9rem rgba(0,0,0,.13); }
  .pa-select-option { display: block; width: 100%; border: 0; background: transparent; color: inherit;
    padding: .5rem .75rem; text-align: left; cursor: pointer; }
  .pa-select-option:hover, .pa-select-option:focus, .pa-select-option.pa-active {
    background: var(--tblr-bg-surface-secondary, #eef2f6); outline: none; }
  .pa-select-group { padding: .45rem .75rem .2rem; font-size: .72rem; font-weight: 700;
    color: var(--tblr-secondary, #667382); text-transform: uppercase; }
  .pa-select-empty { padding: .65rem .75rem; color: var(--tblr-secondary, #667382); }
</style>
<script>
(function () {
  'use strict';
  function init(root) {
    (root || document).querySelectorAll('select.js-searchable-select:not([data-search-enhanced])').forEach(function (select) {
      if (select.disabled || select.multiple) return;
      select.dataset.searchEnhanced = '1';
      var required = select.required;
      select.required = false; // Browser validation must focus the visible input, not a hidden select.
      var wrapper = document.createElement('div');
      wrapper.className = 'pa-select';
      select.parentNode.insertBefore(wrapper, select);
      wrapper.appendChild(select);
      select.style.display = 'none';
      var search = document.createElement('input');
      search.type = 'text'; search.className = 'form-control pa-select-search';
      search.autocomplete = 'off'; search.setAttribute('role', 'combobox');
      search.setAttribute('aria-autocomplete', 'list');
      search.setAttribute('aria-expanded', 'false');
      search.setAttribute('aria-label', select.getAttribute('aria-label') || 'Search and select option');
      search.required = required;
      var placeholder = select.options.length ? select.options[0].textContent.trim() : 'Search options';
      search.placeholder = placeholder;
      var arrow = document.createElement('span'); arrow.className = 'pa-select-chevron'; arrow.textContent = '⌄';
      var panel = document.createElement('div'); panel.className = 'pa-select-options'; panel.hidden = true;
      panel.setAttribute('role', 'listbox');
      wrapper.appendChild(search); wrapper.appendChild(arrow); wrapper.appendChild(panel);
      var choices = Array.from(select.options).map(function (o) {
        return { value: o.value, label: o.textContent.trim(), disabled: o.disabled,
          group: o.parentElement.tagName === 'OPTGROUP' ? o.parentElement.label : '' };
      });
      var active = -1;
      function selectedLabel() {
        var o = select.options[select.selectedIndex];
        return o && o.value !== '' ? o.textContent.trim() : '';
      }
      search.value = selectedLabel();
      function close() { panel.hidden = true; search.setAttribute('aria-expanded', 'false'); active = -1; }
      function choose(item) {
        select.value = item.value;
        search.value = item.value === '' ? '' : item.label;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        close(); search.focus();
      }
      function render(term) {
        panel.replaceChildren(); active = -1;
        var needle = term.toLocaleLowerCase().trim(), lastGroup = null, found = 0;
        choices.forEach(function (item) {
          if (item.disabled || !(item.label + ' ' + item.group).toLocaleLowerCase().includes(needle)) return;
          if (item.group && item.group !== lastGroup) {
            var heading = document.createElement('div'); heading.className = 'pa-select-group';
            heading.textContent = item.group; panel.appendChild(heading);
          }
          lastGroup = item.group;
          var button = document.createElement('button'); button.type = 'button';
          button.className = 'pa-select-option'; button.setAttribute('role', 'option');
          button.textContent = item.label; button.dataset.value = item.value;
          button.addEventListener('click', function () { choose(item); });
          panel.appendChild(button); found++;
        });
        if (!found) {
          var empty = document.createElement('div'); empty.className = 'pa-select-empty';
          empty.textContent = 'No matching options'; panel.appendChild(empty);
        }
        panel.hidden = false; search.setAttribute('aria-expanded', 'true');
      }
      function move(direction) {
        var buttons = Array.from(panel.querySelectorAll('.pa-select-option'));
        if (!buttons.length) return;
        active = (active + direction + buttons.length) % buttons.length;
        buttons.forEach(function (b, i) { b.classList.toggle('pa-active', i === active); });
        buttons[active].scrollIntoView({ block: 'nearest' });
      }
      search.addEventListener('focus', function () { search.select(); render(''); });
      search.addEventListener('input', function () {
        // If the user edits the label, clear the submitted value until a choice is made.
        select.value = '';
        render(search.value);
      });
      search.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') { close(); search.value = selectedLabel(); return; }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
          event.preventDefault(); if (panel.hidden) render(''); move(event.key === 'ArrowDown' ? 1 : -1);
        }
        if (event.key === 'Enter' && !panel.hidden) {
          event.preventDefault();
          var buttons = panel.querySelectorAll('.pa-select-option');
          if (buttons.length) buttons[Math.max(0, active)].click();
        }
      });
      document.addEventListener('pointerdown', function (event) {
        if (!wrapper.contains(event.target)) { close(); search.value = selectedLabel(); }
      });
      select.addEventListener('change', function () { search.value = selectedLabel(); });
      select.form?.addEventListener('submit', function (event) {
        if (required && !select.value) {
          event.preventDefault(); search.setCustomValidity('Select an option from the search results.');
          search.reportValidity(); search.focus();
        } else { search.setCustomValidity(''); }
      });
      search.addEventListener('input', function () { search.setCustomValidity(''); });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { init(document); });
  else init(document);
})();
</script>
