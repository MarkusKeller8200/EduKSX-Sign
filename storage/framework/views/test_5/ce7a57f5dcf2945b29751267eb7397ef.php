<!DOCTYPE html>
<html lang="de-CH">
<head><meta charset="utf-8"><title><?php echo e($headline); ?></title></head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; line-height: 1.5;">
<h1 style="font-size: 20px;"><?php echo e($headline); ?></h1>
<?php $__currentLoopData = $paragraphs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $paragraph): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<p><?php echo e($paragraph); ?></p>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<?php if($action): ?>
<p><a href="<?php echo e($action['url']); ?>" style="font-weight: bold;"><?php echo e($action['label']); ?></a><br><span style="color: #555555;"><?php echo e($action['url']); ?></span></p>
<?php endif; ?>
<p style="color: #555555; font-size: 13px;">Automatische Nachricht von EduKSX-Sign. Bitte nicht antworten.</p>
</body>
</html>
<?php /**PATH /home/claude/EduKSX-Sign/resources/views/mail/message.blade.php ENDPATH**/ ?>