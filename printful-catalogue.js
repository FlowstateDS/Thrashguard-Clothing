(() => {
  const section = document.querySelector('#collection');
  const cards = section?.querySelector('.cards');
  const status = document.querySelector('#catalogue-status');
  if (!cards || !status) return;
  fetch('printful-catalogue.php', {headers: {'Accept':'application/json'}, cache:'no-store'})
    .then(async response => { if (!response.ok) throw new Error('Catalogue unavailable'); return response.json(); })
    .then(data => {
      if (data.status !== 'connected' || !Array.isArray(data.products)) return;
      if (!data.products.length) { status.textContent = 'Our first collection is coming soon.'; return; }
      const frag = document.createDocumentFragment();
      for (const product of data.products) {
        const figure = document.createElement('figure'); figure.className = 'product';
        const visual = document.createElement('div'); visual.className = 'image';
        if (product.image && product.image.startsWith('https://')) {
          const img = document.createElement('img'); img.src = product.image; img.alt = product.name; img.loading = 'lazy'; img.referrerPolicy = 'no-referrer'; visual.append(img);
        }
        const caption = document.createElement('figcaption');
        const name = document.createElement('strong'); name.textContent = product.name;
        const label = document.createElement('small'); label.textContent = 'Coming soon';
        caption.append(name,label); figure.append(visual,caption); frag.append(figure);
      }
      cards.replaceChildren(frag); cards.classList.add('printful-products');
      status.textContent = 'Explore our upcoming collection. Online ordering is not yet available.';
      section.querySelector('.eyebrow').textContent = 'Collection';
    }).catch(() => {});
})();
