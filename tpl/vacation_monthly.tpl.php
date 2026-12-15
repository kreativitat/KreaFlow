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
                <select name="year" id="vacations-monthly-year">
                <?php foreach (($report['years'] ?? array($selectedYear)) as $year): ?>
                    <option value="<?php echo (int) $year; ?>"<?php echo $year === $selectedYear ? ' selected' : ''; ?>><?php echo (int) $year; ?></option>
                <?php endforeach; ?>
                </select>
                <button class="button" type="submit"><?php echo $langs->trans('Refresh'); ?></button>
            </form>
            <?php if (!empty($user->rights->dolizsynch->shift->schedule_vacations_view)): ?>
            <a class="butAction" href="<?php echo dol_buildpath('/kreaflow/leaves/zsvacations.php', 1) . '?year=' . $selectedYear; ?>"><?php echo dol_escape_htmltag($langs->trans('VacationMonthlyAnnual')); ?></a>
            <?php endif; ?>
            <?php if ($report): ?><a class="butAction" id="vacations-monthly-print" target="_blank" rel="noopener noreferrer" href="<?php echo dol_buildpath('/kreaflow/leaves/zsvacations_monthly_print.php', 1) . '?year=' . (int) $selectedYear; ?>"><?php echo $langs->trans('Print'); ?> / PDF</a><?php endif; ?>
        </div>
    </div>
    <p class="opacitymedium"><?php echo dol_escape_htmltag($mysoc->name); ?></p>
    <?php if ($report): ?>
    <p class="opacitymedium"><?php echo dol_escape_htmltag($langs->trans('VacationMonthlyMethod')); ?></p>
    <?php if ($report['invalid_records']): ?><div class="warning"><?php echo dol_escape_htmltag($langs->trans('VacationMonthlyInvalid', $report['invalid_records'])); ?></div><?php endif; ?>
    <?php if (!$report['has_vacation_type']): ?><div class="warning"><?php echo dol_escape_htmltag($langs->trans('VacationMonthlyNoType')); ?></div><?php endif; ?>
    <nav class="kf-vacation-monthly-navigation" aria-label="<?php echo dol_escape_htmltag($langs->trans('VacationMonthlyNavigation')); ?>">
        <?php foreach ($report['months'] as $month => $employees): ?>
        <a href="#vacations-month-<?php echo (int) $month; ?>"><?php echo dol_escape_htmltag($langs->trans('Month' . sprintf('%02d', $month))); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php foreach ($report['months'] as $month => $employees): ?>
    <section class="kf-vacation-monthly-section" id="vacations-month-<?php echo (int) $month; ?>">
        <h2><?php echo dol_escape_htmltag($langs->trans('Month' . sprintf('%02d', $month))); ?> <span class="badge"><?php echo count($employees); ?></span></h2>
        <?php if (!$employees): ?><p class="opacitymedium"><?php echo dol_escape_htmltag($langs->trans('VacationMonthlyEmpty')); ?></p><?php endif; ?>
        <?php foreach ($employees as $employee): ?>
        <article class="kf-vacation-monthly-employee">
            <h3><a href="<?php echo dol_buildpath('/user/card.php', 1) . '?id=' . (int) $employee['id']; ?>"><?php echo dol_escape_htmltag($employee['name']); ?></a></h3>
            <p class="kf-vacation-monthly-total"><?php echo KreaFlowVacationReport::number($employee['calendar_days']) . ' ' . dol_escape_htmltag($langs->trans('VacationMonthlyCalendarDays')); ?> (<?php echo KreaFlowVacationReport::number($employee['weekdays']) . ' ' . dol_escape_htmltag($langs->trans('VacationMonthlyWeekdays')); ?>)</p>
            <table class="liste kf-vacation-monthly-table">
                <thead><tr class="liste_titre">
                <?php foreach (array('Ref', 'DateStart', 'EndDate', 'VacationMonthlyWeekdays', 'VacationMonthlyCalendarDays') as $label): ?>
                    <th scope="col"><?php echo dol_escape_htmltag($langs->trans($label)); ?></th>
                <?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($employee['periods'] as $period): ?>
                    <tr class="oddeven">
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
                </tbody>
            </table>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endforeach; endif; ?>
</div>
