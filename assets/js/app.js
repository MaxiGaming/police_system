// ── Modal helpers ──────────────────────────────────────────────────────
function openModal(id) {
  const el = document.getElementById(id);
  if (el) { el.style.display = 'flex'; document.body.style.overflow = 'hidden'; }
}
function closeModal(id) {
  const el = document.getElementById(id);
  if (el) { el.style.display = 'none'; document.body.style.overflow = ''; }
}
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') document.querySelectorAll('.modal-overlay').forEach(m => { m.style.display = 'none'; document.body.style.overflow = ''; });
});
document.addEventListener('click', e => {
  if (e.target.classList.contains('modal-overlay')) { e.target.style.display = 'none'; document.body.style.overflow = ''; }
});

// ── Copy to clipboard ──────────────────────────────────────────────────
function copyToClipboard(text, btn) {
  navigator.clipboard.writeText(text).then(() => {
    const orig = btn.textContent;
    btn.textContent = '✓ Kopiert';
    setTimeout(() => btn.textContent = orig, 1500);
  });
}

// ── Setup Wizard: DB mode toggle ───────────────────────────────────────
function setDbMode(mode) {
  document.querySelectorAll('.db-mode-btn').forEach(b => b.classList.toggle('selected', b.dataset.mode === mode));
  document.getElementById('db-fields').style.display = mode === 'db' ? 'block' : 'none';
  document.getElementById('db-manual-info').style.display = mode === 'manual' ? 'block' : 'none';
  document.querySelector('input[name="db_mode"]').value = mode;
}

// ── Setup Wizard: module toggle ────────────────────────────────────────
function toggleModule(el, key) {
  const inp = document.querySelector(`input[name="${key}"]`);
  const active = el.classList.toggle('active');
  inp.value = active ? '1' : '0';
  el.querySelector('.module-check').textContent = active ? '✓' : '';
}

// ── Permission toggle ──────────────────────────────────────────────────
function togglePerm(el, perm) {
  const active = el.classList.toggle('active');
  el.querySelector('.perm-check').textContent = active ? '✓' : '';
  updatePermInput();
}
function updatePermInput() {
  const active = [...document.querySelectorAll('.perm-item.active')].map(el => el.dataset.perm);
  const inp = document.getElementById('permissions-input');
  if (inp) inp.value = active.join(',');
}

// ── Confirm delete ─────────────────────────────────────────────────────
function confirmDelete(url, label) {
  if (confirm(`Wirklich löschen: "${label}"?`)) window.location.href = url;
}

// ── Auto-hide alerts ───────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.alert:not(.no-autohide)').forEach(a => {
    setTimeout(() => { a.style.transition = 'opacity .5s'; a.style.opacity = '0'; setTimeout(() => a.remove(), 500); }, 4000);
  });
});
