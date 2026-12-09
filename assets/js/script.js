/**
 * RTO Course API - Admin Dashboard Core Script Interactivity Engine
 */
jQuery(document).ready(function($) {
    
    // 1. Interactive Click-to-Copy Shortcodes
    $(document).on('click', '.rto-clickable-code', function() {
        var $element = $(this);
        var $clone = $element.clone();
        $clone.find('.rto-copy-tooltip').remove();
        var textToCopy = $clone.text().trim();

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(textToCopy).then(function() {
                triggerCopyFeedback($element);
            }).catch(function() {
                fallbackCopyText($element, textToCopy);
            });
        } else {
            fallbackCopyText($element, textToCopy);
        }
    });

    function triggerCopyFeedback($element) {
        $element.addClass('copied');
        setTimeout(function() {
            $element.removeClass('copied');
        }, 1500);
    }

    function fallbackCopyText($element, text) {
        var $temp = $("<textarea>").css({ position: "absolute", left: "-9999px", top: "0" });
        $("body").append($temp);
        $temp.val(text).select();
        try {
            document.execCommand("copy");
            triggerCopyFeedback($element);
        } catch (err) {
            console.error('Copy fallback error:', err);
        }
        $temp.remove();
    }


    // 2. Upstream AJAX Connection Diagnostics
    $('#rto-api-test-btn').on('click', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var $result = $('#rto-api-test-result');

        $btn.prop('disabled', true).text('Testing connection...');
        $result.text('').css('color', '#666');

        $.post(ajaxurl, {
            action: 'csar_api_test_connection',
            nonce: $btn.data('nonce')
        }, function(response) {
            $btn.prop('disabled', false).text('Test Upstream Connection');
            if (response.success) {
                $result.text('✅ Connection Successful! Found ' + response.data.count + ' active enrollment fields.').css('color', '#46b450');
            } else {
                $result.text('❌ Connection Failed: ' + response.data.message).css('color', '#dc3232');
            }
        }).fail(function() {
            $btn.prop('disabled', false).text('Test Upstream Connection');
            $result.text('❌ Server-side AJAX execution error.').css('color', '#dc3232');
        });
    });

        // 3. WordPress Media Library Picker for Course Customizations
    $(document).on('click', '.csar-media-upload-btn', function(e) {
        e.preventDefault();

        if (typeof wp === 'undefined' || typeof wp.media === 'undefined') {
            alert('WordPress Media Library failed to load. Please hard-refresh the page (Ctrl + F5).');
            return;
        }

        var $wrap = $(this).closest('.csar-media-field');
        var $idInput = $wrap.find('.csar-media-id');
        var $preview = $wrap.find('.csar-media-preview');
        var $removeBtn = $wrap.find('.csar-media-remove-btn');

        var frame = wp.media({
            title: 'Select Course Hero Image',
            button: { text: 'Use This Image' },
            library: { type: 'image' },
            multiple: false
        });

        frame.on('select', function() {
            var attachment = frame.state().get('selection').first().toJSON();
            var imgUrl = (attachment.sizes && attachment.sizes.medium) ? attachment.sizes.medium.url : attachment.url;
            $idInput.val(attachment.id);
            $preview.attr('src', imgUrl).show();
            $removeBtn.show();
        });

        frame.open();
    });


    // 4. Live Ticker Speed & Course Filter Control
    function getActiveTickerCodes() {
        var mode = $('input[name="csar_ticker_filter_mode"]:checked').val();
        if (mode !== 'specific') {
            return '';
        }
        return $.trim($('#csar-ticker-codes-input').val()).toUpperCase();
    }

    function buildTickerShortcodeString(speed, codes) {
        var sc = '[csar_course_ticker speed="' + speed + '"';
        if (codes !== '') {
            sc += ' codes="' + $('<div>').text(codes).html() + '"';
        }
        sc += ']';
        return sc;
    }

    function updateTickerSpeedPreview(speedVal) {
        var speed = parseInt(speedVal, 10);
        if (isNaN(speed) || speed < 1) {
            speed = 5;
        }

        var codes = getActiveTickerCodes();
        var $codeBox = $('#csar-ticker-shortcode-box');
        if ($codeBox.length) {
            $codeBox.html(buildTickerShortcodeString(speed, codes) + '<span class="rto-copy-tooltip">Copied!</span>');
        }

        var $wrapper = $('#csar-ticker-preview-container .rto-ticker-wrapper');
        if ($wrapper.length) {
            var cardCount = $wrapper.find('.rto-ticker-card').length / 2;
            var totalDuration = Math.max(15, Math.round(cardCount * speed));
            $wrapper.css('--csar-ticker-duration', totalDuration + 's');
        }
    }

    function fetchTickerPreview() {
        var speed = parseInt($('#csar-ticker-speed-input').val(), 10) || 5;
        var codes = getActiveTickerCodes();
        var $btn = $('#csar-ticker-apply-filter-btn');
        var $container = $('#csar-ticker-preview-container');

        updateTickerSpeedPreview(speed);

        if (!$btn.length || !$container.length) {
            return;
        }

        $btn.prop('disabled', true).text('Updating...');
        $container.css('opacity', '0.5');

        $.post(ajaxurl, {
            action: 'csar_preview_course_ticker',
            nonce: $btn.data('nonce'),
            speed: speed,
            codes: codes
        }, function(response) {
            $btn.prop('disabled', false).text('Apply Filter');
            $container.css('opacity', '1');
            if (response.success) {
                $container.html(response.data.html);
            } else {
                $container.html('<div class="rto-ticker-error">' + $('<div>').text(response.data.message).html() + '</div>');
            }
        }).fail(function() {
            $btn.prop('disabled', false).text('Apply Filter');
            $container.css('opacity', '1').html('<div class="rto-ticker-error">Failed to load ticker preview.</div>');
        });
    }

    $('#csar-ticker-speed-input').on('input change', function() {
        var val = $(this).val();
        $('#csar-ticker-speed-preset').val(val);
        updateTickerSpeedPreview(val);
    });

    $('#csar-ticker-speed-preset').on('change', function() {
        var val = $(this).val();
        $('#csar-ticker-speed-input').val(val);
        updateTickerSpeedPreview(val);
    });

    $('input[name="csar_ticker_filter_mode"]').on('change', function() {
        var mode = $(this).val();
        if (mode === 'specific') {
            $('#csar-ticker-specific-controls').slideDown(150);
            updateTickerSpeedPreview($('#csar-ticker-speed-input').val());
        } else {
            $('#csar-ticker-specific-controls').slideUp(150);
            fetchTickerPreview();
        }
    });

    $('.csar-ticker-course-checkbox').on('change', function() {
        var selectedCodes = [];
        $('.csar-ticker-course-checkbox:checked').each(function() {
            selectedCodes.push($(this).val());
        });
        $('#csar-ticker-codes-input').val(selectedCodes.join(', '));
        fetchTickerPreview();
    });

    $('#csar-ticker-codes-input').on('input', function() {
        updateTickerSpeedPreview($('#csar-ticker-speed-input').val());
    });

    $('#csar-ticker-apply-filter-btn').on('click', function(e) {
        e.preventDefault();
        fetchTickerPreview();
    });

    // 5. Live Course Details Code Selector & Shortcode Updater
    function updateCourseDetailsShortcode(rawCode) {
        var code = $.trim(rawCode).toUpperCase();
        var $codeBox = $('#csar-details-shortcode-box');
        if ($codeBox.length && code !== '') {
            $codeBox.html('[csar_course_details code="' + $('<div>').text(code).html() + '"]<span class="rto-copy-tooltip">Copied!</span>');
        }
        return code;
    }

    function fetchCourseDetailsPreview(rawCode) {
        var code = updateCourseDetailsShortcode(rawCode);
        var $btn = $('#csar-details-preview-btn');
        var $container = $('#csar-details-preview-container');

        if (!code || !$btn.length) {
            return;
        }

        $btn.prop('disabled', true).text('Loading...');
        $container.css('opacity', '0.5');

        $.post(ajaxurl, {
            action: 'csar_preview_course_details',
            nonce: $btn.data('nonce'),
            code: code
        }, function(response) {
            $btn.prop('disabled', false).text('Load Preview');
            $container.css('opacity', '1');
            if (response.success) {
                $container.html(response.data.html);
            } else {
                $container.html('<div class="rto-table-error">' + $('<div>').text(response.data.message).html() + '</div>');
            }
        }).fail(function() {
            $btn.prop('disabled', false).text('Load Preview');
            $container.css('opacity', '1').html('<div class="rto-table-error">Failed to load course preview.</div>');
        });
    }

    $('#csar-details-course-select').on('change', function() {
        var selected = $(this).val();
        $('#csar-details-code-input').val(selected);
        fetchCourseDetailsPreview(selected);
    });

    $('#csar-details-code-input').on('input', function() {
        updateCourseDetailsShortcode($(this).val());
    });
    
    $('#csar-details-preview-btn').on('click', function(e) {
        e.preventDefault();
        fetchCourseDetailsPreview($('#csar-details-code-input').val());
    });

    //Courses Grid Filter & Shortcode Generator
    function updateCoursesGridBuilder() {
        var mode = $('input[name="csar_grid_filter_mode"]:checked').val();
        var $specificWrap = $('#csar-grid-specific-wrap');
        var $shortcodeInput = $('#csar-grid-shortcode-input');
        var $cards = $('.rto-grid-container .rto-course-grid-card');

        if (mode === 'specific') {
            $specificWrap.slideDown(150);
            var selectedCodes = [];
            $('.csar-grid-code-cb:checked').each(function() {
                selectedCodes.push($(this).val());
            });

            if (selectedCodes.length > 0) {
                $shortcodeInput.val('[csar_courses_grid codes="' + selectedCodes.join(',') + '"]');
            } else {
                $shortcodeInput.val('[csar_courses_grid codes=""]');
            }

            $cards.each(function() {
                var code = String($(this).data('course-code') || '').toUpperCase();
                $(this).toggle(selectedCodes.indexOf(code) !== -1);
            });
        } else {
            $specificWrap.slideUp(150);
            $shortcodeInput.val('[csar_courses_grid]');
            $cards.show();
        }
    }

    $(document).on('change', 'input[name="csar_grid_filter_mode"], .csar-grid-code-cb', updateCoursesGridBuilder);


});
