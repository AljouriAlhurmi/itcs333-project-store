// Login
const loginForm = document.getElementById("login-form");

if (loginForm) {
    loginForm.addEventListener("submit", async function (e) {
        e.preventDefault();
        hideBanner();

        const username = document.getElementById("username").value;
        const password = document.getElementById("password").value;
        const message = document.getElementById("message");

        const res = await apiFetch("/api/auth/login", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                username: username,
                password: password
            })
        });

        if (!res) return;

        if (res.status === 200) {
            window.location.href = "account.html";
        } else {
            message.textContent = "Invalid username or password.";
        }
    });
}

// Register
const registerForm = document.getElementById("register-form");

if (registerForm) {
    registerForm.addEventListener("submit", async function (e) {
        e.preventDefault();
        hideBanner();

        const username = document.getElementById("username").value;
        const password = document.getElementById("password").value;
        const message = document.getElementById("message");

        const res = await apiFetch("/api/auth/register", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                username: username,
                password: password
            })
        });

        if (!res) return;

        if (res.status === 201) {
            window.location.href = "login.html";
        } else if (res.status === 409) {
            message.textContent = "Username already exists.";
        } else if (res.status === 422) {
            message.textContent = "Please complete all fields.";
        } else {
            message.textContent = "Registration failed.";
        }
    });
}

// Current user
async function loadAccount() {
    const userId = document.getElementById("user-id");

    if (!userId) return;

    const res = await apiFetch("/api/auth/me");

    if (!res) return;

    if (res.status === 401) {
        window.location.href = "login.html";
        return;
    }

    if (res.status === 200) {
        const user = await res.json();

        userId.textContent = user.id;

        document.getElementById("account-username").textContent =
            user.username;

        if (user.is_admin === 1) {
            document.getElementById("account-type").textContent =
                "Admin";
        } else {
            document.getElementById("account-type").textContent =
                "Customer";
        }
    }
}

// Logout
const logoutButton = document.getElementById("logout-button");

if (logoutButton) {
    logoutButton.addEventListener("click", async function () {
        hideBanner();

        const res = await apiFetch("/api/auth/logout", {
            method: "POST"
        });

        if (!res) return;

        if (res.status === 200) {
            window.location.href = "login.html";
        } else {
            document.getElementById("message").textContent =
                "Logout failed.";
        }
    });
}

loadAccount();