<?php echo $headline; ?>


<?php $__currentLoopData = $paragraphs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $paragraph): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<?php echo $paragraph; ?>


<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<?php if($action): ?>
<?php echo $action['label']; ?>: <?php echo $action['url']; ?>


<?php endif; ?>
Automatische Nachricht von EduKSX-Sign. Bitte nicht antworten.
<?php /**PATH /home/claude/EduKSX-Sign/resources/views/mail/message-text.blade.php ENDPATH**/ ?>