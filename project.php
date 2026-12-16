<?php

/**
 * The module's project page. REDCap provides $module, its header and footer, and the form's CSRF token.
 *
 * @var \DrMayu7\FhirOntologyCompanion\FhirOntologyCompanion $module
 */

use DrMayu7\FhirOntologyCompanion\TagReader;

if (!$module->getUser()->hasDesignRights()) {
    echo '<p>This page needs Project Design and Setup rights.</p>';
    return;
}

$show = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE);
$sources = $module->taggedSourceFields();
$report = ($_POST['action'] ?? '') === 'fill-missing' ? $module->fillMissing() : null;
?>
<h4>FHIR Ontology Companion</h4>
<p style="max-width: 1000px">
    The fields that this module's action tags link to each Source field. A problem turns off only the Source field it is
    listed under. A warning turns off nothing.
</p>
<?php if ($sources === []) : ?>
    <p>No field in this project has one of these tags: <code>@SCT-TERM-OF</code>, <code>@SCT-TERM-TYPE</code>,
        <code>@SCT-SEMTAG-OF</code>, <code>@SCT-VERSION-OF</code>. REDCap's action tag list in the Online Designer
        explains them.</p>
    <?php return ?>
<?php endif ?>
<?php if ($report !== null) : ?>
    <p><b>Rows filled: <?= $report['filled'] ?>. Already filled: <?= $report['alreadyFilled'] ?>.
        Rows blanked: <?= $report['blanked'] ?>.</b></p>
    <?php if ($report['unknownCodes'] !== []) : ?>
        <p>Codes the terminology server doesn't know, which may be wrong or from another Edition. The next run tries
            them again:</p>
        <ul id="unknown-codes">
            <?php foreach ($report['unknownCodes'] as $code => $rows) : ?>
                <li><?= $show("$code: $rows " . ($rows === 1 ? 'row' : 'rows')) ?></li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
    <?php if ($report['problems'] !== []) : ?>
        <p>Not filled, or only partly:</p>
        <ul id="not-filled">
            <?php foreach ($report['problems'] as $problem) : ?>
                <li><?= $show($problem) ?></li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
<?php endif ?>
<form method="post">
    <p style="max-width: 1000px">This version doesn't check locks: it also fills and blanks fields on locked forms and records.</p>
    <p><button type="submit" name="action" value="fill-missing" class="btn btn-primary btn-sm">Fill missing</button></p>
</form>
<table class="table table-bordered" style="max-width: 1000px">
    <thead>
        <tr>
            <th scope="col">Source field</th>
            <th scope="col">Status</th>
            <th scope="col">Filled fields</th>
            <th scope="col">Problems and warnings</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($sources as $source) : ?>
            <tr>
                <th scope="row"><?= $show($source['field'] === '' ? '(none)' : $source['field']) ?></th>
                <td><?= $source['problems'] === [] ? 'OK' : 'Turned off' ?></td>
                <td>
                    <ul>
                        <?php foreach ($source['filled'] as $filled) : ?>
                            <li><?= $show($filled['field'] . ': ' . TagReader::FILLED_FIELDS[$filled['tag']]) ?>
                                <?= $filled['termType'] === null ? '' : $show("({$filled['termType']})") ?></li>
                        <?php endforeach ?>
                    </ul>
                </td>
                <td>
                    <ul>
                        <?php foreach ($source['problems'] as $problem) : ?>
                            <li>Problem: <?= $show($problem) ?></li>
                        <?php endforeach ?>
                        <?php foreach ($source['warnings'] as $warning) : ?>
                            <li>Warning: <?= $show($warning) ?></li>
                        <?php endforeach ?>
                    </ul>
                </td>
            </tr>
        <?php endforeach ?>
    </tbody>
</table>
