/* global jQuery, rrzeFaudirAjax */

/** Initialize the FAUdir admin controls present on this WordPress screen. */
jQuery(($) => {
  /** Request a cache clear for the current site after the administrator confirms. */
  $('#clear-cache-button').on('click', function () {
    if (!window.rrzeFaudirAjax) return;
    if (confirm(rrzeFaudirAjax.confirm_clear_cache)) {
      $.post(rrzeFaudirAjax.ajax_url, {
        action: 'rrze_faudir_clear_cache',
        security: rrzeFaudirAjax.clear_cache_nonce
      }).done(function (resp) {
        alert(resp && resp.success ? resp.data : rrzeFaudirAjax.clear_cache_error);
      }).fail(function () {
        alert(rrzeFaudirAjax.clear_cache_error);
      });
    }
  });

  // --- Import FAU Person ---
  function rrzeFaudirModalOpen() {
    var $m = $('#rrze-faudir-modal');
    $m.attr('aria-hidden', 'false').addClass('is-open');
  }

  function rrzeFaudirModalClose() {
    var $m = $('#rrze-faudir-modal');
    $m.attr('aria-hidden', 'true').removeClass('is-open');
  }

  function rrzeFaudirSetModalContent(txt) {
    $('#rrze-faudir-modal-content').html(txt);
  }

  $('#rrze-faudir-modal').on('click', '[data-modal-close="1"]', function () {
    rrzeFaudirModalClose();
  });

  $(document).on('keydown', function (e) {
    if (e.key === 'Escape') {
      rrzeFaudirModalClose();
    }
  });

  // --- Import FAU Person ---
  $('#import-fau-person-button').on('click', function () {
    if (!window.rrzeFaudirAjax) return;
    if (!confirm(rrzeFaudirAjax.confirm_import)) return;

    rrzeFaudirSetModalContent('Running import ...');
    rrzeFaudirModalOpen();

    $.post(rrzeFaudirAjax.ajax_url, {
      action: 'rrze_faudir_import_fau_person',
      security: rrzeFaudirAjax.api_nonce
    }).done(function (response) {
      if (response && response.success && response.data && typeof response.data.text !== 'undefined') {
	rrzeFaudirSetModalContent(response.data.text || 'Done.');
      } else {
	rrzeFaudirSetModalContent('No contact from FAU Person imported.');
      }
    }).fail(function () {
      rrzeFaudirSetModalContent('An error occurred during the import.');
    });
  });

  /**
   * Bind the directory search and publication actions to the contacts tab.
   *
   * @param {JQuery} $form Person search form.
   */
  function initPersonSearch($form) {
    const $fields = $form.find('input[type="text"]');
    const $submit = $form.find('button[type="submit"]');
    const $spinner = $form.find('.spinner');
    const $status = $form.siblings('.faudir-person-search__status');
    const $results = $form.siblings('#contacts-list');
    let searching = false;

    /**
     * Apply the same trimmed criteria to button clicks and native Enter submissions.
     *
     * @return {boolean} Whether a new search can start.
     */
    function validateSearch() {
      let hasTerm = false;
      let valid = true;
      /** Count Unicode characters in name fields, including characters outside the BMP. */
      $fields.each(function () {
        const value = this.value.trim();
        if (value) hasTerm = true;
        if (this.id !== 'given-name' && this.id !== 'family-name') return;

        const tooShort = Array.from(value).length === 1;
        const errorId = this.id + '-error';
        $('#' + errorId).prop('hidden', !tooShort);
        $(this).attr('aria-invalid', tooShort ? 'true' : null)
          .attr('aria-describedby', tooShort ? errorId : null);
        if (tooShort) valid = false;
      });
      const enabled = hasTerm && valid && !searching;
      $submit.prop('disabled', !enabled);
      return enabled;
    }

    /**
     * Report WordPress errors as plain text, with a fallback for network and nonce failures.
     *
     * @param {Object} [response] WordPress AJAX response or failed request.
     */
    function showSearchError(response) {
      const message = response?.responseJSON?.data ?? response?.data;
      const text = typeof message === 'string' && message ? message : rrzeFaudirAjax.search_failed_text;
      $status.addClass('is-error').text(text);
    }

    /**
     * Display server-rendered results and announce a summary instead of reading every card.
     *
     * @param {Object} response WordPress AJAX response.
     */
    function showResults(response) {
      if (!response || !response.success || typeof response.data !== 'string') {
        showSearchError(response);
        return;
      }

      $results.html(response.data);
      const count = $results.find('.contact-card').length;
      const $empty = $results.find('.faudir-person-search__empty');
      if (count) {
        const heading = rrzeFaudirAjax.search_results_text.replace('%d', count);
        $status.empty().append($('<h2>').text(heading));
      } else if ($empty.length) {
        $status.empty().append($empty);
      } else {
        $results.empty();
        showSearchError();
      }
    }

    /**
     * Keep the submitted values visible while a request is pending.
     *
     * @param {boolean} busy Whether the directory is being queried.
     */
    function setSearching(busy) {
      searching = busy;
      $fields.prop('readOnly', busy);
      $spinner.toggleClass('is-active', busy);
      $results.attr('aria-busy', String(busy));
      validateSearch();
    }

    /**
     * Search once for the current criteria without reloading the settings page.
     *
     * @param {JQuery.Event} event Native form submission.
     */
    function search(event) {
      event.preventDefault();
      if (!validateSearch()) return;

      setSearching(true);
      $results.empty();
      $status.removeClass('is-error').text(rrzeFaudirAjax.searching_text);
      $.post(rrzeFaudirAjax.ajax_url, {
        action: 'rrze_faudir_search_person',
        security: rrzeFaudirAjax.api_nonce,
        person_id: $('#person-id').val().trim(),
        given_name: $('#given-name').val().trim(),
        family_name: $('#family-name').val().trim(),
        email: $('#email').val().trim()
      }).done(showResults).fail(showSearchError).always(setSearching.bind(null, false));
    }

    /** Publish the selected profile, with feedback local to its result card. */
    function publishPerson() {
      const $button = $(this);
      const $error = $button.siblings('[role="alert"]');
      const originalLabel = $button.contents().detach();
      $button.prop('disabled', true).text(rrzeFaudirAjax.publishing_text);
      $error.empty();

      /** Allow another attempt and keep the original action label and icon. */
      function showPublishError() {
        $button.empty().append(originalLabel).prop('disabled', false);
        $error.text(rrzeFaudirAjax.publish_failed_text);
      }

      /**
       * Show a link only when the current user can edit the newly published profile.
       *
       * @param {Object} response WordPress AJAX response with the editor URL.
       */
      function showEditLink(response) {
        if (!response?.success || !response.data) {
          showPublishError();
          return;
        }
        if (!response.data.edit_url) {
          $button.replaceWith($('<span>', { role: 'status' }).text(response.data.message || rrzeFaudirAjax.saved_text));
          return;
        }
        const $link = $('<a>', { href: response.data.edit_url, class: 'edit-person button' })
          .append('<span class="dashicons dashicons-edit" aria-hidden="true"></span>')
          .append(document.createTextNode(rrzeFaudirAjax.edit_text));
        $button.replaceWith($link);
        if (document.activeElement === document.body) $link.trigger('focus');
      }

      $.post(rrzeFaudirAjax.ajax_url, {
        action: 'rrze_faudir_create_custom_person',
        security: rrzeFaudirAjax.api_nonce,
        person_name: $button.attr('data-name'),
        person_id: $button.attr('data-id'),
        functions: $button.data('functionLabel') || []
      }).done(showEditLink).fail(showPublishError);
    }

    $fields.on('input', validateSearch);
    $form.on('submit', search);
    $results.on('click', '.add-person', publishPerson);
    validateSearch();
  }

  const $personSearch = $('#search-person-form');
  if ($personSearch.length && window.rrzeFaudirAjax) {
    initPersonSearch($personSearch);
  }

  // --- Orgsuche ---
  if ($('#search-org-form').length) {
    $('#search-org-form').on('submit', function (e) {
      e.preventDefault();
      if (!window.rrzeFaudirAjax) return;

      var searchTerm = $('#org-search').val().trim();
      if (!searchTerm) {
        $('#organizations-list').html('<p>Please enter a search term.</p>');
        return;
      }

      $.post(rrzeFaudirAjax.ajax_url, {
        action: 'rrze_faudir_search_org',
        security: rrzeFaudirAjax.api_nonce,
        search_term: searchTerm
      }).done(function (response) {
        $('#organizations-list').html(response.success ? response.data : '<p>' + response.data + '</p>');
      }).fail(function () {
        $('#organizations-list').html('<p>An error occurred during the request.</p>');
      });
    });

    $('#search-org-form input').on('keypress', function (e) {
      if (e.which === 13) {
        e.preventDefault();
        $('#search-org-form').submit();
      }
    });
  }
  if ($('#rrze-faudir-refresh-person-data').length) {
    /** Fetch the stored profile and show the result in its editor metabox. */
    $('#rrze-faudir-refresh-person-data').on('click', function () {
      if (!window.rrzeFaudirAjax) return;

      var $btn = $('#rrze-faudir-refresh-person-data');
      var $spinner = $('#rrze-faudir-refresh-spinner');
      var $out = $('#rrze-faudir-refresh-result');

      var postId = $('#rrze-faudir-refresh-postid').val();

      $out.removeClass('notice notice-error notice-success inline').empty();

      $btn.prop('disabled', true);
      $spinner.addClass('is-active');

      $.post(rrzeFaudirAjax.ajax_url, {
        action: rrzeFaudirAjax.refresh_action,
        security: rrzeFaudirAjax.refresh_nonce,
        post_id: postId
      }).done(function (resp) {
        var data = resp && resp.data;
        var success = resp && resp.success;
        var fallback = success ? rrzeFaudirAjax.refresh_success_text : rrzeFaudirAjax.refresh_unknown_text;
        var message = (data && data.message) || fallback;
        $out.addClass('notice inline').addClass(success ? 'notice-success' : 'notice-error')
          .append($('<p>').text(message));

        if (data && data.reload && window.confirm(message + "\n\n" + rrzeFaudirAjax.refresh_reload_confirm)) {
          window.location.reload();
        }
      }).fail(function (xhr) {
        var data = xhr.responseJSON && xhr.responseJSON.data;
        $out.addClass('notice notice-error inline')
          .append($('<p>').text((data && data.message) || rrzeFaudirAjax.refresh_failed_text));
      }).always(function () {
        $spinner.removeClass('is-active');
        $btn.prop('disabled', false);
      });
    });
  }
});


