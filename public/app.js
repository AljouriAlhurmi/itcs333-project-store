
'use strict';

// Display error messages
function showBanner(message) {
  const banner = document.getElementById('error-banner');
  if (!banner) return;
  banner.textContent = message;
  banner.style.display = 'block';
}

function hideBanner() {
  const banner = document.getElementById('error-banner');
  if (banner) banner.style.display = 'none';
}

// API fetch with graceful degradation
async function apiFetch(path, options) {
  try {
    const res = await fetch(path, options);

    if (res.status === 503) {
      showBanner('A service is temporarily unavailable (503). Some features may not work.');
      return null;
    }

    return res;
  } catch (e) {
    showBanner('A service is unreachable. Some features may not work.');
    return null;
  }
}

// Prevent HTML injection
function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
  }[c]));
}

// Load categories from the database
async function loadCategories() {
  try {
    const res = await apiFetch('/api/catalog/categories');

    if (!res) return;

    if (!res.ok) {
      showBanner('Unable to load categories.');
      return;
    }

    const body = await res.json();
    const select = document.getElementById('category-filter');

    if (!select || !Array.isArray(body.data)) return;

    select.innerHTML = '<option value="">All Categories</option>';

    body.data.forEach(category => {
      const option = document.createElement('option');
      option.value = category.id;
      option.textContent = category.name;
      select.appendChild(option);
    });

  } catch (e) {
    showBanner('Unable to load categories.');
  }
}

// Load, search and filter products
async function loadProducts() {
  hideBanner();

  const list = document.getElementById('product-list');
  const search = document.getElementById('search-input');
  const category = document.getElementById('category-filter');

  if (!list) return;

  const params = new URLSearchParams();

  if (search && search.value.trim()) {
    params.set('q', search.value.trim());
  }

  if (category && category.value) {
    params.set('category_id', category.value);
  }

  let url = '/api/catalog/products';

  if (params.toString()) {
    url += '?' + params.toString();
  }

  list.textContent = 'Loading products...';

  try {
    const res = await apiFetch(url);

    if (!res) {
      list.textContent = 'Products are currently unavailable.';
      return;
    }

    if (!res.ok) {
      showBanner('Unable to load products.');
      list.textContent = '';
      return;
    }

    const body = await res.json();

    if (!Array.isArray(body.data)) {
      showBanner('Invalid product data.');
      list.textContent = '';
      return;
    }

    if (body.data.length === 0) {
      list.textContent = 'No products found.';
      return;
    }

    list.innerHTML = body.data.map(p => `
      <div class="card">
        <h3>${escapeHtml(p.name)}</h3>

        <p class="price">
          $${Number(p.price).toFixed(2)}
        </p>

        <p class="stock">
          ${Number(p.stock) > 0
            ? 'In Stock: ' + Number(p.stock)
            : 'Out of Stock'}
        </p>

        <button type="button"
                class="details-btn"
                data-id="${Number(p.id)}">
          View Details
        </button>
      </div>
    `).join('');

    list.querySelectorAll('.details-btn').forEach(button => {
      button.addEventListener('click', () => {
        viewProductDetails(button.dataset.id);
      });
    });

  } catch (e) {
    showBanner('Unable to load products.');
    list.textContent = '';
  }
}

// Display details of a selected product
async function viewProductDetails(id) {
  hideBanner();

  const section = document.getElementById('product-details');
  const content = document.getElementById('details-content');

  if (!section || !content) return;

  section.hidden = true;

  try {
    const res = await apiFetch(
      '/api/catalog/products/' + encodeURIComponent(id)
    );

    if (!res) return;

    if (res.status === 404) {
      showBanner('Product not found.');
      return;
    }

    if (!res.ok) {
      showBanner('Unable to load product details.');
      return;
    }

    const product = await res.json();

    const select = document.getElementById('category-filter');

    const categoryOption = select
      ? Array.from(select.options).find(
          option => option.value === String(product.category_id)
        )
      : null;

    const categoryName = categoryOption
      ? categoryOption.textContent
      : 'Category ' + product.category_id;

    content.innerHTML = `
      <h3>${escapeHtml(product.name)}</h3>
      <p><strong>Product ID:</strong> ${Number(product.id)}</p>
      <p><strong>Category:</strong> ${escapeHtml(categoryName)}</p>
      <p><strong>Price:</strong> $${Number(product.price).toFixed(2)}</p>
      <p><strong>Available Stock:</strong> ${Number(product.stock)}</p>
    `;

    section.hidden = false;

    section.scrollIntoView({
      behavior: 'smooth'
    });

  } catch (e) {
    showBanner('Unable to load product details.');
  }
}

// Initialize catalog page
document.addEventListener('DOMContentLoaded', async () => {

  const search = document.getElementById('search-input');
  const category = document.getElementById('category-filter');
  const searchBtn = document.getElementById('search-btn');
  const resetBtn = document.getElementById('reset-btn');
  const closeBtn = document.getElementById('close-details');
  const details = document.getElementById('product-details');

  searchBtn?.addEventListener('click', loadProducts);

  category?.addEventListener('change', loadProducts);

  search?.addEventListener('keydown', event => {
    if (event.key === 'Enter') {
      loadProducts();
    }
  });

  resetBtn?.addEventListener('click', () => {
    if (search) search.value = '';
    if (category) category.value = '';
    if (details) details.hidden = true;

    loadProducts();
  });

  closeBtn?.addEventListener('click', () => {
    if (details) details.hidden = true;
  });

  await loadProducts();
  await loadCategories();
});
