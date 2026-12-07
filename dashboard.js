document.addEventListener("DOMContentLoaded", function() {

    const userData = localStorage.getItem("coffeeShopUser");

    if (!userData) {
        alert("Please login first!");
        window.location.href = "index.html";
        return;
    }

    const user = JSON.parse(userData);

    const welcomeMessage = document.getElementById("welcomeMessage");

    welcomeMessage.textContent =
        "Welcome back, " + user.fullname + "! ☕";

    const logoutBtn = document.getElementById("logoutBtn");

    logoutBtn.addEventListener("click", function() {

        if (confirm("Are you sure you want to logout?")) {

            localStorage.removeItem("coffeeShopUser");

            window.location.href = "index.html";

        }

    });

});
