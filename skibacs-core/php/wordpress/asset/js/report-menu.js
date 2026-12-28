jQuery(document).ready(function ($) {
    const startDateInput = $("#start_date");
    const endDateInput = $("#end_date");

    startDateInput.on("change", function () {
        const startDate = new Date($(this).val());
        const endDate = new Date(endDateInput.val());

        // Update end_date if it is earlier than start_date
        if (endDate < startDate || !endDateInput.val()) {
            endDateInput.val($(this).val());
        }
    });

    $("#toggle-fold").on("click", function () {
        let $foldableContainer = $(".foldable-container");
        let $sign = $(this).find("span"); // Target the span inside the button

        $foldableContainer.toggleClass("expanded");

        // Toggle the text inside the <span> instead of the button itself
        $sign.text($foldableContainer.hasClass("expanded") ? "−" : "+");
    });

});