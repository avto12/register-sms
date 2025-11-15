jQuery(function($){
    let smsTimer = null;
    let verifyTimer = null;
    let lastCheckedCode = '';

    /* ---------- ზედა ბანერის helper ---------- */
    function showSmsNotice(type, message){
        // type: 'success' | 'error'
        let $wrap = $('#sms-notice-wrap');

        if (!$wrap.length){
            $wrap = $('<div id="sms-notice-wrap" class="sms-notice-wrap"></div>');
            $('body').append($wrap);
        }

        const $note = $('<div class="sms-notice"></div>')
            .addClass(type === 'error' ? 'sms-notice--error' : 'sms-notice--success')
            .text(message);

        $wrap.append($note);

        setTimeout(function(){
            $note.addClass('is-visible');
        }, 10);

        setTimeout(function(){
            $note.removeClass('is-visible');
            setTimeout(function(){
                $note.remove();
            }, 300);
        }, 5000);
    }

    /* ---------- ტაიმერი ღილაკზე ---------- */

    function resetButton($btn){
        if (smsTimer){
            clearInterval(smsTimer);
            smsTimer = null;
        }
        $btn.removeClass('start_timeline'); // ტაიმერი გაჩერდა → კლასი მოვხსნათ
        $btn.prop('disabled', false).text(SmsReg.labels.send);
    }

    function startCountdown($btn, seconds){
        let left = seconds;

        // ტაიმერი დაიწყო
        $btn.addClass('start_timeline');

        $btn.prop('disabled', true)
            .text(SmsReg.labels.resend_in.replace('%s', left));

        smsTimer = setInterval(function(){
            left--;
            if (left <= 0){
                clearInterval(smsTimer);
                smsTimer = null;

                $btn.removeClass('start_timeline'); // დასრულდა → კლასი მოვხსნათ

                $btn.prop('disabled', false)
                    .text(SmsReg.labels.resend);
            } else {
                $btn.text(SmsReg.labels.resend_in.replace('%s', left));
            }
        }, 1000);
    }

    /* ---------- SMS კოდის გაგზავნა ---------- */

    $('#send_sms_code').on('click', function(e){
        e.preventDefault();

        const $btn  = $(this);
        const phone = $('#reg_billing_phone').val().trim();

        if (!phone){
            showSmsNotice('error', SmsReg.labels.phone_required);
            $('#reg_billing_phone').focus();
            return;
        }

        if ($btn.prop('disabled')){
            return;
        }

        $btn.prop('disabled', true).text(SmsReg.labels.sending);

        $.post(SmsReg.ajax_url, {
            action: 'send_sms_code',
            nonce:  SmsReg.nonce,
            phone:  phone
        })
            .done(function(res){
                if (res && res.success){
                    const msg = res.data && res.data.message
                        ? res.data.message
                        : SmsReg.labels.sent;

                    showSmsNotice('success', msg);

                    const sec = res.data && res.data.expires ? res.data.expires : 60;
                    startCountdown($btn, sec);
                    $('#reg_sms_code').focus();
                } else {
                    const msg = res && res.data && res.data.message
                        ? res.data.message
                        : SmsReg.labels.error;

                    showSmsNotice('error', msg);
                    resetButton($btn);
                }
            })
            .fail(function(){
                showSmsNotice('error', SmsReg.labels.error);
                resetButton($btn);
            });
    });

    /* ---------- SMS კოდის გადამოწმება (დედაუნსით, 1-ჯერ) ---------- */

    $('#reg_sms_code').on('keyup', function(){
        const code  = $(this).val().trim();
        const phone = $('#reg_billing_phone').val().trim();

        // ყოველ keyup-ზე ძველი ტაიმერი გავაჩეროთ
        if (verifyTimer){
            clearTimeout(verifyTimer);
            verifyTimer = null;
        }

        // 6 ციფრამდე საერთოდ ვერიფიკაცია არ ხდება
        if (code.length !== 6){
            return;
        }

        if (!phone){
            showSmsNotice('error', SmsReg.labels.phone_required);
            $('#reg_billing_phone').focus();
            return;
        }

        // 400ms-ზე ერთხელ, როცა აკრეფას დაასრულებს
        verifyTimer = setTimeout(function(){
            // თუ ამავე კოდს უკვე შევამოწმეთ – აღარ გავუშვათ
            if (code === lastCheckedCode){
                return;
            }
            lastCheckedCode = code;

            $.post(SmsReg.ajax_url, {
                action: 'verify_sms_code',
                nonce:  SmsReg.nonce,
                phone:  phone,
                sms:    code
            })
                .done(function(res){
                    if (res && res.success){
                        const msg = res.data && res.data.message
                            ? res.data.message
                            : SmsReg.labels.verified;

                        showSmsNotice('success', msg);
                    } else {
                        const msg = res && res.data && res.data.message
                            ? res.data.message
                            : SmsReg.labels.error;

                        showSmsNotice('error', msg);
                    }
                })
                .fail(function(){
                    showSmsNotice('error', SmsReg.labels.error);
                });

        }, 400); // 0.4 წამი პაუზა ბოლო კლიკიდან
    });
});