'use strict';

const productSelect = document.getElementById('product');
const quantityInput = document.getElementById('quantity');
const cartItems = document.getElementById('cart-items');
const totalElement = document.getElementById('total');
const emptyMessage = document.getElementById('empty-message');

const products = {};

// Load available products.
async function loadCartProducts() {
    const res = await apiFetch('/api/catalog/products');

    if (!res || !res.ok) {
        return;
    }

    const body = await res.json();

    body.data.forEach(product => {
        products[product.id] = product.name;

        const option = document.createElement('option');

        option.value = product.id;
        option.textContent =
            `${product.name} - $${Number(product.price).toFixed(2)}`;

        productSelect.appendChild(option);
    });
}

// Display the shopping cart.
async function loadCart() {
    const res = await apiFetch('/api/cart');

    if (!res) {
        return;
    }

    const body = await res.json();

    if (res.status === 401) {
        showBanner('Please log in to view your shopping cart.');
        return;
    }

    if (!res.ok) {
        showBanner(body.error || 'Could not load cart.');
        return;
    }

    cartItems.innerHTML = '';

    emptyMessage.style.display =
        body.data.length === 0 ? 'block' : 'none';

    body.data.forEach(item => {
        const row = document.createElement('tr');

        const name = products[item.product_id] ||
            `Product #${item.product_id}`;

        row.innerHTML = `
            <td>${escapeHtml(name)}</td>

            <td>$${Number(item.unit_price).toFixed(2)}</td>

            <td>
                <input
                    type="number"
                    id="qty-${item.id}"
                    min="1"
                    value="${item.qty}"
                >
            </td>

            <td>$${Number(item.subtotal).toFixed(2)}</td>

            <td>
                <button class="update-button"
                    onclick="updateCartItem(${item.id})">
                    Update
                </button>

                <button class="remove-button"
                    onclick="removeCartItem(${item.id})">
                    Remove
                </button>
            </td>
        `;

        cartItems.appendChild(row);
    });

    totalElement.textContent = Number(body.total).toFixed(2);
}

// Add product to the cart.
document.getElementById('add-form')
    .addEventListener('submit', async function (event) {

        event.preventDefault();
        hideBanner();

        const productId = Number(productSelect.value);
        const qty = Number(quantityInput.value);

        if (!productId || !Number.isInteger(qty) || qty < 1) {
            showBanner('Please select a product and valid quantity.');
            return;
        }

        const res = await apiFetch('/api/cart', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                product_id: productId,
                qty: qty
            })
        });

        if (!res) {
            return;
        }

        if (!res.ok) {
            const body = await res.json();
            showBanner(body.error);
            return;
        }

        quantityInput.value = 1;

        await loadCart();
    });

// Update product quantity.
async function updateCartItem(id) {
    hideBanner();

    const qty = Number(
        document.getElementById(`qty-${id}`).value
    );

    if (!Number.isInteger(qty) || qty < 1) {
        showBanner('Quantity must be at least 1.');
        return;
    }

    const res = await apiFetch(`/api/cart/${id}`, {
        method: 'PATCH',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            qty: qty
        })
    });

    if (!res) {
        return;
    }

    if (!res.ok) {
        const body = await res.json();
        showBanner(body.error);
        return;
    }

    await loadCart();
}

// Remove product from the cart.
async function removeCartItem(id) {
    hideBanner();

    const res = await apiFetch(`/api/cart/${id}`, {
        method: 'DELETE'
    });

    if (!res) {
        return;
    }

    if (!res.ok) {
        const body = await res.json();
        showBanner(body.error);
        return;
    }

    await loadCart();
}

// Initialize the page.
document.addEventListener('DOMContentLoaded', async () => {
    await loadCartProducts();
    await loadCart();
});