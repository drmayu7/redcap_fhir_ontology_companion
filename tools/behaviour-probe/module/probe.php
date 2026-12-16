<?php

/**
 * The module's project page. REDCap provides $module, its header and footer, and the form's CSRF token.
 *
 * @var \DrMayu7\BehaviourProbe\BehaviourProbe $module
 */

if (!$module->getUser()->hasDesignRights()) {
    echo '<p>This page needs Project Design and Setup rights.</p>';
    return;
}

$message = $module->handlePagePost($_POST);
$show = static fn ($text): string => htmlspecialchars((string) $text, ENT_QUOTES);
?>
<h4>Behaviour Probe</h4>
<div class="red" style="max-width: 800px; margin-bottom: 1em">
    <b>UNSAFE.</b> This page overwrites data on purpose, including locked data. Use it only on a test REDCap, in a
    project with no patient data. It writes only while the project is in Development status.
</div>

<?php if ($message !== null) : ?>
    <p><b><?= $show($message) ?></b></p>
<?php endif ?>

<form method="post" style="max-width: 800px">
    <input type="hidden" name="action" value="write">
    <p><label>Record ID<br><input name="record" required></label></p>
    <p><label>Event ID (the number after <code>event_id=</code> in the form's web address)<br>
        <input name="event" type="number" min="1" required></label></p>
    <p><label>Instance (1 if the form doesn't repeat)<br>
        <input name="instance" type="number" min="1" value="1" required></label></p>
    <p><label>Field name<br><input name="field" required></label></p>
    <p><label>What to do<br>
        <select name="what">
            <option value="read">Only read the value and the locks</option>
            <option value="dictionary">Only show how the data dictionary lists the field</option>
            <option value="text">Write short text, once in each overwrite mode</option>
            <option value="blank">Write a blank, once in each overwrite mode</option>
            <option value="long">Write 4,096 characters, once in each overwrite mode</option>
        </select></label></p>
    <p><label>When<br>
        <select name="when">
            <option value="now">Now</option>
            <option value="cron">From the cron (writes only)</option>
        </select></label></p>
    <p><button type="submit">Go</button></p>
</form>

<form method="post">
    <input type="hidden" name="action" value="setting">
    <p><button type="submit">Write a system setting</button></p>
</form>

<h5>Log, newest first</h5>
<form method="post">
    <input type="hidden" name="action" value="clear">
    <p><button type="submit">Clear the log</button></p>
</form>
<?php foreach ($module->logEntries() as $entry) : ?>
    <p style="margin-bottom: 0"><b><?= $show($entry['message']) ?></b> <?= $show($entry['timestamp']) ?></p>
    <pre style="max-width: 800px; white-space: pre-wrap"><?= $show($entry['details']) ?></pre>
<?php endforeach ?>
