jQuery(document).ready(function ($) {
    'use strict';

    // Escape HTML to prevent XSS from API responses
    function escHtml(s) { return $('<div>').text(String(s)).html(); }

    $('#authyo_chatlead_test_btn').on('click', function () {
        var email = $('#authyo_chatlead_test_email').val();
        var $btn = $(this);
        var $res = $('#authyo_chatlead_test_result');

        if (!email) {
            alert(authyoChatLeadTestParams.i18n.enter_email);
            return;
        }

        $btn.prop('disabled', true).text(authyoChatLeadTestParams.i18n.sending);
        $res.text('');
        $('#authyo_chatlead_test_verify_area').hide();
        $('#authyo_chatlead_verify_result').text('');
        $('#authyo_chatlead_test_otp').val('');
        $('#authyo_chatlead_test_mask_id').val('');

        // console.log('Authyo ChatLead: Sending Test OTP Request', { email: email });
        $.ajax({
            url: authyoChatLeadTestParams.ajaxurl,
            method: 'POST',
            data: {
                action: 'authyo_chatlead_test_otp',
                email: email,
                _wpnonce: authyoChatLeadTestParams.nonce
            },
            success: function (response) {
                // console.log('Authyo ChatLead: Send Test OTP Response', response);
                $btn.prop('disabled', false).text(authyoChatLeadTestParams.i18n.send_test_otp);

                // Check for API-level success within the response
                if (response.success && response.data && response.data.success) {
                    var debugInfo = escHtml(JSON.stringify(response.data, null, 2));
                    $res.css('color', 'green').html(authyoChatLeadTestParams.i18n.otp_sent_success + '<br><pre style="background:#f0f0f0; padding:10px; margin-top:5px; font-size:11px;">' + debugInfo + '</pre>');

                    // Robust maskId extraction
                    var maskId = null;
                    var apiData = response.data;
                    if (apiData.data && apiData.data.results && apiData.data.results[0] && apiData.data.results[0].maskId) {
                        maskId = apiData.data.results[0].maskId;
                    } else if (apiData.results && apiData.results[0] && apiData.results[0].maskId) {
                        maskId = apiData.results[0].maskId;
                    } else if (apiData.maskId) {
                        maskId = apiData.maskId;
                    } else if (apiData.data && apiData.data.maskId) {
                        maskId = apiData.data.maskId;
                    }

                    if (maskId) {
                        $('#authyo_chatlead_test_mask_id').val(maskId);
                        // console.log('Authyo ChatLead: Captured maskId from response', maskId);
                    }

                    $('#authyo_chatlead_test_verify_area').show();
                } else {
                    // Handle API failure or AJAX wrapper error
                    var errorMsg = escHtml(response.data.message || response.data || 'Unknown error');
                    var errorDebug = response.data ? escHtml(JSON.stringify(response.data, null, 2)) : '';
                    $res.css('color', 'red').html('Error: ' + errorMsg + (errorDebug ? '<br><pre style="background:#ffecec; padding:10px; margin-top:5px; font-size:11px; border:1px solid red;">' + errorDebug + '</pre>' : ''));
                }
            },
            error: function (xhr) {
                // console.error('Authyo ChatLead: Send Test OTP AJAX Error', xhr);
                $btn.prop('disabled', false).text(authyoChatLeadTestParams.i18n.send_test_otp);
                $res.css('color', 'red').text(authyoChatLeadTestParams.i18n.network_error);
            }
        });
    });

    $('#authyo_chatlead_test_verify_btn').on('click', function (e) {
        e.preventDefault();
        var email = $('#authyo_chatlead_test_email').val();
        var otp = $('#authyo_chatlead_test_otp').val();
        var maskId = $('#authyo_chatlead_test_mask_id').val();
        var $btn = $(this);
        var $res = $('#authyo_chatlead_verify_result');

        if (!otp) {
            alert(authyoChatLeadTestParams.i18n.enter_otp);
            return;
        }

        $btn.prop('disabled', true).text(authyoChatLeadTestParams.i18n.verifying);
        $res.text('');

        var verifyData = {
            action: 'authyo_chatlead_verify_test_otp',
            email: email,
            otp: otp,
            maskId: maskId,
            _wpnonce: authyoChatLeadTestParams.nonce
        };
        // console.log('Authyo ChatLead: Sending Verify Test OTP Request', verifyData);

        $.ajax({
            url: authyoChatLeadTestParams.ajaxurl,
            method: 'POST',
            data: verifyData,
            success: function (response) {
                // console.log('Authyo ChatLead: Verify Test OTP Response', response);
                $btn.prop('disabled', false).text(authyoChatLeadTestParams.i18n.verify_otp);

                if (response.success && response.data && response.data.success) {
                    var debugInfo = escHtml(JSON.stringify(response.data, null, 2));
                    $res.css('color', 'green').html(authyoChatLeadTestParams.i18n.verified_success + '<br><pre style="background:#f0f0f0; padding:10px; margin-top:5px; font-size:11px;">' + debugInfo + '</pre>');
                } else {
                    var errorData = response.data;
                    var debugHtml = '';

                    if (typeof errorData === 'object' && errorData.api_response) {
                        var apiJson = escHtml(JSON.stringify(errorData.api_response, null, 2));
                        debugHtml = '<br><strong>API Details:</strong><pre style="background:#ffecec; padding:10px; margin-top:5px; font-size:11px; border:1px solid red;">' + apiJson + '</pre>';
                        errorData = errorData.message || 'API Error';
                    } else if (typeof errorData === 'object') {
                        errorData = JSON.stringify(errorData);
                    }

                    $res.css('color', 'red').html(authyoChatLeadTestParams.i18n.verification_failed + ' ' + escHtml(errorData) + debugHtml);
                }
            },
            error: function (xhr) {
                // console.error('Authyo ChatLead: Verify Test OTP AJAX Error', xhr);
                $btn.prop('disabled', false).text(authyoChatLeadTestParams.i18n.verify_otp);
                $res.css('color', 'red').text(authyoChatLeadTestParams.i18n.verify_network_error);
            }
        });
    });
});
