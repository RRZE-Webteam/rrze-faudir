<?php
/**
 * Group the existing table fields into two columns, omitting unused columns.
 *
 * @var array[] $rows Pre-rendered fields by group, or an unescaped error message.
 */
defined('ABSPATH') || exit;

if (!$rows) {
    return;
}

$columns = [];
if (array_column($rows, 'person')) {
    $columns['person'] = __('Person', 'rrze-faudir');
}
if (array_column($rows, 'contact')) {
    $columns['contact'] = __('Contact', 'rrze-faudir');
}
?>
<table class="format-table is-grouped">
    <?php if ($columns) : ?>
        <thead>
            <tr>
                <?php foreach ($columns as $label) : ?>
                    <th scope="col"><?php echo esc_html($label); ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
    <?php endif; ?>
    <tbody>
        <?php foreach ($rows as $row) : ?>
            <?php if (isset($row['error'])) : ?>
                <tr>
                    <td class="faudir-error" colspan="<?php echo max(1, count($columns)); ?>">
                        <?php echo esc_html($row['error']); ?>
                    </td>
                </tr>
                <?php continue; ?>
            <?php endif; ?>
            <tr itemscope itemtype="https://schema.org/Person">
                <?php foreach ($columns as $group => $label) : ?>
                    <td class="faudir-<?php echo esc_attr($group); ?>">
                        <?php if (!empty($row[$group])) : ?>
                            <?php if (isset($row[$group]['image'])) : ?>
                                <div class="faudir-image"><?php echo $row[$group]['image']; ?></div>
                            <?php endif; ?>
                            <div class="faudir-table-fields">
                                <?php foreach ($row[$group] as $field => $html) : ?>
                                    <?php if ($field !== 'image') : ?>
                                        <div class="faudir-<?php echo esc_attr($field); ?>"><?php echo $html; ?></div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
