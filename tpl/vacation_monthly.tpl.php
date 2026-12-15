<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
?>
<div class="kf-vacation-monthly">
    <div class="kf-vacation-monthly-header">
        <h2><?php echo dol_escape_htmltag($pageTitle); ?></h2>
        <div class="kf-vacation-monthly-controls">
            <form method="get" id="vacations-monthly-filter">
                <label for="vacations-monthly-year"><?php echo $langs->trans('Year'); ?>:</label>
                <select class="flat" name="year" id="vacations-monthly-year">
                <?php foreach (($report['years'] ?? array($selectedYear)) as $year): ?>
                    <option value="<?php echo (int) $year; ?>"<?php echo $year === $selectedYear ? ' selected' : ''; ?>><?php echo (int) $year; ?></option>
                <?php endforeach; ?>
                </select>
                <button class="button" type="submit"><?php echo $langs->trans('Refresh'); ?></button>
            </form>
            <?php if ($report): ?>
            <form method="get" action="<?php echo dol_buildpath('/kreaflow/leaves/zsvacations_monthly_print.php', 1); ?>" target="_blank" rel="noopener noreferrer">
                <input type="hidden" name="year" value="<?php echo (int) $selectedYear; ?>">
                <button class="button" type="submit" id="vacations-monthly-print"><?php echo $langs->trans('Print'); ?> / PDF</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <p class="opacitymedium kf-vacation-monthly-company"><?php echo dol_escape_htmltag($mysoc->name); ?></p>
    <?php if ($report): ?>
    <?php if ($report['invalid_records']): ?><div class="warning"><?php echo dol_escape_htmltag($langs->trans('VacationMonthlyInvalid', $report['invalid_records'])); ?></div><?php endif; ?>
    <?php if (!$report['has_vacation_type']): ?><div class="warning"><?php echo dol_escape_htmltag($langs->trans('VacationMonthlyNoType')); ?></div><?php endif; ?>
    <table class="liste kf-vacation-monthly-table">
        <thead><tr class="liste_titre">
        <?php foreach (array('VacationMonthlyEmployee', 'Ref', 'DateStart', 'EndDate', 'VacationMonthlyWeekdays', 'VacationMonthlyCalendarDays') as $label): ?>
            <th scope="col"><?php echo dol_escape_htmltag($langs->trans($label)); ?></th>
        <?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($report['months'] as $month => $employees): ?>
            <tr class="kf-vacation-monthly-month"><th scope="colgroup" colspan="6"><?php echo dol_escape_htmltag($langs->trans('Month' . sprintf('%02d', $month))); ?></th></tr>
            <?php if (!$employees): ?><tr class="kf-vacation-monthly-empty"><td colspan="6" class="opacitymedium"><?php echo dol_escape_htmltag($langs->trans('VacationMonthlyEmpty')); ?></td></tr><?php endif; ?>
            <?php foreach ($employees as $employee): ?>
                <?php foreach ($employee['periods'] as $periodIndex => $period): ?>
                <tr class="oddeven kf-vacation-monthly-period<?php echo $periodIndex === 0 ? ' kf-vacation-monthly-employee-start' : ''; ?>">
                    <td class="kf-vacation-monthly-name" data-label="<?php echo dol_escape_htmltag($langs->trans('VacationMonthlyEmployee')); ?>">
                        <a href="<?php echo dol_buildpath('/user/card.php', 1) . '?id=' . (int) $employee['id']; ?>"><?php echo dol_escape_htmltag($employee['name']); ?></a>
                        <?php if ($periodIndex === 0): ?><small class="kf-vacation-monthly-total"><?php echo KreaFlowVacationReport::number($employee['calendar_days']) . ' ' . dol_escape_htmltag($langs->trans('VacationMonthlyCalendarDays')); ?> (<?php echo KreaFlowVacationReport::number($employee['weekdays']) . ' ' . dol_escape_htmltag($langs->trans('VacationMonthlyWeekdays')); ?>)</small><?php endif; ?>
                    </td>
                    <td data-label="<?php echo dol_escape_htmltag($langs->trans('Ref')); ?>">
                    <?php if (KreaFlowMonthlyVacationReport::canEdit($conf, $user)): ?>
                        <a href="<?php echo dol_buildpath('/kreaflow/leaves/card.php', 1) . '?id=' . (int) $period['id'] . '&amp;action=edit'; ?>">LV<?php echo (int) $period['id']; ?> · <?php echo dol_escape_htmltag($langs->trans('Modify')); ?></a>
                    <?php else: ?>
                        LV<?php echo (int) $period['id']; ?>
                    <?php endif; ?>
                    </td>
                    <td data-label="<?php echo dol_escape_htmltag($langs->trans('DateStart')); ?>"><?php echo (new DateTimeImmutable($period['start']))->format('d/m/Y'); ?></td>
                    <td data-label="<?php echo dol_escape_htmltag($langs->trans('EndDate')); ?>"><?php echo (new DateTimeImmutable($period['end']))->format('d/m/Y'); ?></td>
                    <td data-label="<?php echo dol_escape_htmltag($langs->trans('VacationMonthlyWeekdays')); ?>"><?php echo KreaFlowVacationReport::number($period['weekdays']); ?></td>
                    <td data-label="<?php echo dol_escape_htmltag($langs->trans('VacationMonthlyCalendarDays')); ?>"><?php echo KreaFlowVacationReport::number($period['calendar_days']); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
