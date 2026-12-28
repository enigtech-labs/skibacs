jQuery(document).ready(function($) {

    console.log('Gravity Forms Booking script loaded.');
    console.log('form_id: ' + gform_custom_script_vars.form_id);
    console.log('lodge_id: ' + gform_custom_script_vars.lodge_id);

    function isEmpty(str) {
        return str === null || str === undefined || str.trim().length === 0;
    }

    function setProgressStatus(msg) {
        var formId = gform_custom_script_vars.form_id;
        var progress_status = $('#field_' + formId + '_72');
        progress_status.html( isEmpty(msg) ? '' : '<p style="color: red;">' + msg + '</p>');
    }

    var roomRequestVersion = 0;

    function updateRoomType() {
        var requestVersion = ++roomRequestVersion;
        var formId = gform_custom_script_vars.form_id;
        var arrival = $('#input_' + formId + '_4');
        var departure = $('#input_' + formId + '_5');
        var invitationCode = $('#input_' + formId + '_1');

        // If arrival date is set but departure date is not, set departure date to arrival date
        if (arrival.val() && !departure.val()) {
            departure.val(arrival.val());
        }

        // If ariival date or departure date is not set, show error message
        if (!arrival.val() || !departure.val()) {
            setProgressStatus( 'Please select both arrival and departure dates.' );
        }

        // if both arrival and departure dates are set ...
        else {

            // If arrival date is after departure date, show error message
            if (new Date(arrival.val()) >= new Date(departure.val()) ) {
                setProgressStatus( 'Arrival date must be before departure date.' );
            }

            // If arrival date is before departure date, search for available rooms
            else {
                // Clear room type field
                var roomTypeField = $('#field_' + formId + '_6 .gfield_radio');
                roomTypeField.empty().css('list-style', 'none');
                setProgressStatus( 'Searching for available rooms...' );

                // Get available rooms for selected dates
                $.ajax({
                    url: gform_custom_script_vars.ajax_url + "?gfid=" + formId + "&lodge_id=" + gform_custom_script_vars.lodge_id,
                    type: 'POST',
                    data: {
                        action: 'get_available_rooms_for_dropdown',
                        arrival_date: arrival.val(),
                        departure_date: departure.val(),
                        invitation_code: invitationCode.val(),
                    },

                    // Update room type field with available rooms
                    success: function(response) {
                        if (requestVersion !== roomRequestVersion) {
                            return;
                        }

                        // Add available rooms to room type field
                        if (response.success) {
                            roomTypeField.empty();
                            $.each(response.data, function(index, room) {
                                var id = 'choice_' + formId + '_6_' + index;
                                roomTypeField.append(
                                    '<li class="gchoice_' + id + '">' +
                                        '<input name="input_6" type="radio" value="' + room.value + '" id="' + id + '" />' +
                                        '<label for="' + id + '">' + room.text + '</label>' +
                                    '</li>'
                                );
                            });
                            setProgressStatus( '' );
                        }

                        // If no rooms are available, show error message
                        else {
                            setProgressStatus( 'Internal error. Please try again.' );
                        }
                    }
                });
            }
        }
    }

    function roomType2Capacity(roomType) {
        var roomSpec = gform_custom_script_vars.room_specifications || {};
        var capacity = roomSpec[roomType];
        return capacity ? parseInt(capacity) : 0;
    }

    function updateSeason() {
        var formId = gform_custom_script_vars.form_id;
        var arrivalDate = $('#input_' + formId + '_4').val();
        var seasonField = $('#input_' + formId + '_21');

        if (arrivalDate) {
            var date = new Date(arrivalDate);
            var month = date.getMonth() + 1;

            if (month >= 11 || month < 5) {
                seasonField.val('Winter');
            } else {
                seasonField.val('Summer');
            }
            seasonField.trigger('change');
        }
    }

    function postRoomUpdated() {
        var formId = gform_custom_script_vars.form_id;
        var roomType = $('#gform_' + formId + ' input[name="input_6"]:checked').val();

        if (roomType) {
            $('#input_' + formId + '_41').val(roomType);

            var capacity = roomType2Capacity(roomType);
            $('#input_' + formId + '_71').val(capacity);
            $('#input_' + formId + '_71').trigger('change');

            $('#input_' + formId + '_9').attr('max', capacity);

            var number_of_persons = parseInt($('#input_' + formId + '_9').val(), 10) || 0;
            if (number_of_persons > capacity) {
                $('#input_' + formId + '_9').val(capacity);
            }
        }
    }

    // Function to handle offline payment checkbox
    function handleOfflinePayment() {
        var formId = gform_custom_script_vars.form_id;
        var offlinePaymentChecked = $('#choice_' + formId + '_83_1').is(':checked'); // Checkbox ID 83
        var subtotal = parseFloat($('#input_' + formId + '_66').val().replace(/[^0-9.-]+/g,"")) || 0; // Subtotal field ID 66
        var discount = parseFloat($('#input_' + formId + '_81').val().replace(/[^0-9.-]+/g,"")) || 0; // Discount field ID 81
        var adjustmentField = $('#input_' + formId + '_86'); // Price adjustment field ID 86

        if (offlinePaymentChecked) {
            // Calculate the amount to adjust to make total zero
            var adjustmentAmount = -(subtotal - discount);
            adjustmentField.val(adjustmentAmount.toFixed(2));
        } else {
            // Reset adjustment field when checkbox is unchecked
            adjustmentField.val(0);
        }
        // Gravity Forms' product module listens for native change events.
        adjustmentField.get(0).dispatchEvent(new Event('change', { bubbles: true }));
    }

    gform.addFilter('gform_datepicker_options_pre_init', function(options, formId, fieldId) {
        if (Number(formId) === Number(gform_custom_script_vars.form_id) && [4, 5].includes(Number(fieldId))) {
            var tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            tomorrow.setHours(0, 0, 0, 0);
            options.minDate = tomorrow;
        }
        return options;
    });

    $(document).on('input change', '#input_' + gform_custom_script_vars.form_id + '_4, #input_' + gform_custom_script_vars.form_id + '_5', function() {
        updateSeason();
        updateRoomType();
    });

    $(document).on('change', '#gform_' + gform_custom_script_vars.form_id + ' input[name="input_6"]', postRoomUpdated);

    $(document).on('change', '#input_' + gform_custom_script_vars.form_id + '_83', handleOfflinePayment);

    $(document).on('gform_post_render', function(event, formId, currentPage) {
        updateSeason();
        postRoomUpdated();

    });

    if(gform_custom_script_vars.error_message) {
        alert(gform_custom_script_vars.error_message);
    }
});
