<?php
// The site's invite settings: how many people one link admits and how long it lasts.
$inviteMaxRedemptions = (int) ($inviteMaxRedemptions ?? 1);
$inviteDays = (int) ($inviteDays ?? 30);
$inviteValidity = $inviteDays % 360 === 0 ? (($inviteDays / 360) === 1 ? '1 year' : ($inviteDays / 360) . ' years') : $inviteDays . ' days';
?>
<section class="stack" data-invitation-page data-invite-max-redemptions="<?= $inviteMaxRedemptions ?>" data-invite-days="<?= $inviteDays ?>" data-invite-validity="<?= $e($inviteValidity) ?>">
  <article class="card">
    <div data-role="invitation-setup">
      <h1>Generate invite</h1>
      <p data-invite-intro="group"<?= $inviteMaxRedemptions > 1 ? '' : ' hidden' ?>>Anyone with this link can join, up to <span data-role="invite-people-count"><?= $inviteMaxRedemptions ?></span> people. Share it with the people you want here. For an existing username, the new key can act as that account.</p>
      <p data-invite-intro="single"<?= $inviteMaxRedemptions > 1 ? ' hidden' : '' ?>>Anyone with this link can use the invite. Share it only with the intended recipient. For an existing username, the new key can act as that account.</p>
      <form data-invitation-issue-form novalidate>
        <label class="invitation-destination-toggle">
          <input name="include_destination" type="checkbox" data-action="toggle-invitation-destination" aria-controls="invite-destination-fields" aria-expanded="false">
          Include destination URL
        </label>
        <div id="invite-destination-fields" data-role="invitation-destination-fields" hidden>
          <label class="account-key-label" for="invite-destination">Destination (optional)</label>
          <div class="invitation-destination-input">
            <input id="invite-destination" name="destination" type="text" value="" data-source-destination="<?= $e($destination) ?>" placeholder="/threads/example" autocomplete="off" disabled>
            <details class="invitation-destination-menu" data-role="invitation-destination-menu">
              <summary>Choose destination</summary>
              <div class="button-row button-row-natural invitation-destination-options" data-role="invitation-destination-options">
                <button type="button" data-destination-value="/">Board</button>
                <button type="button" data-destination-value="/activity/">Activity</button>
                <button type="button" data-destination-value="/users/">Users</button>
                <button type="button" data-destination-value="/tools/">Tools</button>
              </div>
            </details>
          </div>
        </div>
        <button type="submit">Generate invite link</button>
        <div class="compose-tools">
          <details class="compose-disclosure compose-tool compose-options invitation-options" data-compose-disclosure="invite">
            <summary>Options <span class="meta" data-role="compose-disclosure-summary"><?= $inviteMaxRedemptions > 1 ? 'Up to ' . $inviteMaxRedemptions . ' people' : '' ?></span></summary>
            <div class="compose-options-list">
              <label class="compose-options-row">
                <span class="compose-options-name">People</span>
                <input type="number" name="max_redemptions" min="1" max="1000" step="1" inputmode="numeric" value="<?= $inviteMaxRedemptions ?>" data-role="invite-max-redemptions">
              </label>
            </div>
          </details>
        </div>
      </form>
    </div>
    <p class="meta" data-role="invitation-feedback" role="status" hidden></p>
    <div data-role="invitation-result" hidden>
      <div class="invitation-qr" data-role="invitation-qr" hidden>
<?php if ($siteDescription !== '' || $invitationReasons !== []): ?>
        <div class="invitation-qr-pitch">
          <h2>You're invited to <?= $e($invitationSiteName) ?></h2>
<?php if ($siteDescription !== ''): ?>
          <p><?= $e($siteDescription) ?></p>
<?php endif; ?>
<?php if ($invitationReasons !== []): ?>
          <ul>
<?php foreach ($invitationReasons as $reason): ?>
            <li><?= $e($reason) ?></li>
<?php endforeach; ?>
          </ul>
<?php endif; ?>
        </div>
<?php endif; ?>
        <figure class="invitation-qr-code">
          <canvas data-role="invitation-qr-code" role="img" aria-label="Invitation QR code. Scan with your phone, or use the invitation link below."></canvas>
          <figcaption>Scan to join<span data-role="invite-people-caption"><?= $inviteMaxRedemptions > 1 ? ' · up to ' . $inviteMaxRedemptions . ' people' : '' ?></span> · valid <?= $e($inviteValidity) ?></figcaption>
        </figure>
      </div>
      <div class="button-row invitation-link-row">
        <input id="invite-link" type="text" aria-label="Invitation link" readonly data-role="invitation-link">
        <button type="button" data-action="copy-invitation-link">Copy</button>
        <button type="button" data-action="new-invitation">New invite</button>
      </div>
    </div>
  </article>
  <article class="card" data-role="invitation-revoke">
    <details>
      <summary>Revoke invite</summary>
      <form data-invitation-revoke-form>
        <label class="account-key-label" for="revoke-invitation-id">Invitation ID</label>
        <input id="revoke-invitation-id" name="invitation_id" type="text" required>
        <label class="account-key-label" for="revoke-verification-hash">Verification hash</label>
        <input id="revoke-verification-hash" name="verification_hash" type="text" required>
        <button type="submit">Revoke invite</button>
      </form>
    </details>
  </article>
</section>
