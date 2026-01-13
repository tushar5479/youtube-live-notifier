jQuery(function ($) {

  // ✅ Check Now
  $(document).on('click', '#yln-check-now', function () {
    const $btn = $(this);
    const $status = $('#yln-check-status');
    const $result = $('#yln-check-result');

    $status.text('Checking...');
    $result.empty();
    $btn.prop('disabled', true);

    $.post(YLN_ADMIN.ajax_url, {
      action: 'yln_check_now',
      nonce: YLN_ADMIN.nonce
    })
      .done(function (res) {
        if (res && res.success) {
          $status.text('Done ✅');
          if (res.data) {
            $result.html('<pre style="background:#fff;border:1px solid #e5e7eb;padding:12px;border-radius:8px;overflow:auto;">' + JSON.stringify(res.data, null, 2) + '</pre>');
          }
        } else {
          $status.text('Failed ❌');
          $result.html('<div style="color:#b91c1c;">' + (res?.data?.message || 'Unknown error') + '</div>');
        }
      })
      .fail(function () {
        $status.text('Failed ❌');
        $result.html('<div style="color:#b91c1c;">Request failed</div>');
      })
      .always(function () {
        $btn.prop('disabled', false);
      });
  });










  // clear notifications

 
// Clear Notifications
$(document).on('click', '#yln-clear-notifications', function () {
  if (!confirm('Are you sure? This will remove all notifications.')) return;

  const $btn = $(this);
  const $status = $('#yln-clear-status');

  $status.text('Clearing...');
  $btn.prop('disabled', true);

  $.post(YLN_ADMIN.ajax_url, {
    action: 'yln_clear_notifications',
    nonce: YLN_ADMIN.nonce
  })
    .done(function (res) {
      if (res && res.success) {
        $status.text('Cleared ✅');
      } else {
        const msg = (res && res.data && res.data.message) ? res.data.message : 'Failed ❌';
        $status.text('Failed ❌ (' + msg + ')');
      }
    })
    .fail(function (xhr) {
      // Useful debug message
      $status.text('Failed ❌ (Request failed)');
      // console.log(xhr.responseText);
    })
    .always(function () {
      setTimeout(() => $status.text(''), 3500);
      $btn.prop('disabled', false);
    });
});






















});

