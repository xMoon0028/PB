// Global JavaScript for interactions

// Confirm deletion
function confirmDelete(entity) {
    return confirm("Are you sure you want to delete this " + entity + "?");
}

// Simple form validation
function validateForm(formId) {
    const form = document.getElementById(formId);
    let valid = true;

    form.querySelectorAll("input[required], select[required]").forEach(input => {
        if (!input.value.trim()) {
            input.style.border = "1px solid red";
            valid = false;
        } else {
            input.style.border = "1px solid #ccc";
        }
    });

    if (!valid) {
        alert("Please fill all required fields.");
    }

    return valid;
}
