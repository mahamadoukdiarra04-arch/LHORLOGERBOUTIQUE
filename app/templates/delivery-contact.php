<label>Téléphone
  <input type="tel" name="phone" inputmode="tel" autocomplete="tel" placeholder="+223 XX XX XX XX" maxlength="32" required value="<?= e($values['phone']) ?>" aria-describedby="phone-help phone-error" <?= array_key_first($errors) === 'phone' ? 'autofocus' : '' ?>>
  <small id="phone-error" role="alert"><?= e($errors['phone'] ?? '') ?></small>
  <small id="phone-help">Indiquez un numéro où vous êtes joignable.</small>
</label>
<label>Quartier
  <input name="district" autocomplete="address-level3" minlength="2" maxlength="150" value="<?= e($values['district']) ?>" required <?= array_key_first($errors) === 'district' ? 'autofocus' : '' ?>>
  <?php if (isset($errors['district'])): ?><small role="alert"><?= e($errors['district']) ?></small><?php endif; ?>
</label>
