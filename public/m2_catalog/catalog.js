function searchCatalog(event) {
  event.preventDefault();
  hideBanner();
  loadCatalog();
}

var catalogForm = document.getElementById('catalog-form');
catalogForm.addEventListener('submit', searchCatalog);
catalogForm.addEventListener('reset', function () {
  setTimeout(loadCatalog, 0);
});
