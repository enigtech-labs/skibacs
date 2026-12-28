jQuery(document).ready(function($) {

    // Trigger AJAX call when Lodge ID, Start Date, and End Date are provided
    $('#input_100_1, #input_100_4, #input_100_8').on('change', function() {

        // var lodgeId = $('#input_100_1').val();
        // var startDate = $('#input_100_4').val();
        // var endDate = $('#input_100_8').val();
        // var invitationCode = $('#input_100_9').val();

        // if (lodgeId && startDate && endDate) {

        //     $.ajax({
        //         url: lodgeRoomAvailability.ajax_url + "?gvid=10255",
        //         method: 'POST',
        //         data: {
        //             action: 'get_blockable_rooms_for_dropdown',
        //             lodge_id: lodgeId,
        //             start_date: startDate,
        //             end_date: endDate,
        //             invitation_code: invitationCode
        //         },
        //         success: function(response) {
        //             console.log("get_blockable_rooms_for_dropdown success:", response);
        //             if (response.success) {
        //                 var availableRooms = response.data;

        //                 console.log(availableRooms);

        //                 // Populate room types and quantities
        //                 $('.gfield_select').each(function(index, dropdown) {
        //                     $(dropdown).empty(); // Clear existing options
        //                     $(dropdown).append('<option value="">Select a room type</option>');

        //                     availableRooms.forEach(function(room) {
        //                         $(dropdown).append('<option value="' + room.type + '" available="' + room.available_rooms + '">' + room.type + ' | available=' + room.available_rooms  + '</option>');
        //                     });
        //                 });
        //             }
        //         },
        //         error: function(jqXHR, textStatus, errorThrown) {
        //             console.error("AJAX request failed:", textStatus, errorThrown);
        //             alert("There was an error processing your request. Please check your network connection and try again.");
        //         }
        //     });
        // }
    });

    // Ensure end date is greater than start date.
    $('input[name="input_4"]').on('change', function() {
        var startDate = $(this).val();
        var endDateField = $('input[name="input_8"]');
        var endDate = endDateField.val();

        if (!endDate || new Date(endDate) < new Date(startDate)) {
            endDateField.val(startDate);
        }
    });

    // Ensure that quantity does not exceed available rooms
    // $('.room-type-dropdown').on('change', function() {
    //     var availableQuantity = $(this).find('option:selected').data('available-quantity');
    //     var quantityFieldId = $(this).attr('id').replace('room_type_', 'quantity_');

    //     $('#' + quantityFieldId).attr('max', availableQuantity);
    // });
});
