const registerForm = document.getElementById("registerForm");

const password = document.getElementById("password");

const confirmPassword =
    document.getElementById("confirmPassword");

const message = document.getElementById("message");

document.querySelectorAll(".toggle-password").forEach(button => {

    button.addEventListener("click", function() {

        const target = document.getElementById(
            this.dataset.target
        );

        if (target.type === "password") {
            target.type = "text";
            this.textContent = "Hide";
        } else {
            target.type = "password";
            this.textContent = "Show";
        }

    });

});

registerForm.addEventListener("submit", function(event) {

    message.textContent = "";

    if (password.value.length < 8) {

        event.preventDefault();

        message.style.color = "red";
        message.textContent =
            "Password must contain at least 8 characters.";

        return;
    }

    if (password.value !== confirmPassword.value) {

        event.preventDefault();

        message.style.color = "red";
        message.textContent = "Passwords do not match!";

        return;
    }

    if (!document.getElementById("agree").checked) {

        event.preventDefault();

        message.style.color = "red";
        message.textContent =
            "Please agree to the Terms and Conditions.";

        return;
    }

});
