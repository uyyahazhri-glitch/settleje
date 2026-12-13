  <script src="<?= e(url('assets/js/script.js')) ?>"></script>
<?php foreach (($extraJs ?? []) as $js): ?>
  <script src="<?= e(url($js)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
