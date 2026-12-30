<?php

namespace App\Support;

/** The team report as an Excel workbook: a summary to read, then sheets to filter and add up. */
class ReportBook
{
    private const LOOKS = [
        'title' => ['size' => 20, 'bold' => true, 'color' => '093160'], 'sub' => ['color' => '5A5664'],
        'key' => ['size' => 14, 'bold' => true, 'color' => 'FFFFFF', 'fill' => '093160', 'wrap' => true, 'align' => 'left'],
        'h2' => ['size' => 13, 'bold' => true, 'color' => '093160'],
        'th' => ['bold' => true, 'color' => 'FFFFFF', 'fill' => '093160', 'wrap' => true], 'thr' => ['bold' => true, 'color' => 'FFFFFF', 'fill' => '093160', 'align' => 'right', 'wrap' => true],
        'text' => ['bottom' => 'DAD8E0', 'wrap' => true], 'soft' => ['bottom' => 'DAD8E0', 'color' => '5A5664', 'align' => 'right'], 'name' => ['bottom' => 'DAD8E0', 'bold' => true, 'wrap' => true],
        'num' => ['bottom' => 'DAD8E0', 'align' => 'right'], 'big' => ['bottom' => 'DAD8E0', 'align' => 'right', 'bold' => true, 'size' => 12],
        'pct' => ['bottom' => 'DAD8E0', 'align' => 'right', 'format' => '0%'], 'bigpct' => ['bottom' => 'DAD8E0', 'align' => 'right', 'bold' => true, 'size' => 12, 'format' => '0%'], 'softpct' => ['bottom' => 'DAD8E0', 'color' => '5A5664', 'align' => 'right', 'format' => '0%'],
        'indent' => ['bottom' => 'DAD8E0', 'align' => 'left', 'wrap' => true, 'indent' => 1], 'dater' => ['bottom' => 'DAD8E0', 'align' => 'right', 'format' => 'dd mmm yyyy'], 'left' => ['bottom' => 'DAD8E0', 'align' => 'left'],
        'date' => ['bottom' => 'DAD8E0', 'align' => 'left', 'format' => 'dd mmm yyyy'], 'latedate' => ['bottom' => 'DAD8E0', 'align' => 'left', 'format' => 'dd mmm yyyy', 'color' => 'C0242B', 'bold' => true],
        'link' => ['bottom' => 'DAD8E0', 'color' => '1F5FBF', 'link' => true],
        'good' => ['bottom' => 'DAD8E0', 'color' => '1E7145', 'bold' => true], 'watch' => ['bottom' => 'DAD8E0', 'color' => '8A5300', 'bold' => true], 'risk' => ['bottom' => 'DAD8E0', 'color' => 'C0242B', 'bold' => true], 'idle' => ['bottom' => 'DAD8E0', 'color' => '5A5664', 'bold' => true],
        'goodr' => ['bottom' => 'DAD8E0', 'color' => '1E7145', 'bold' => true, 'align' => 'right'], 'badr' => ['bottom' => 'DAD8E0', 'color' => 'C0242B', 'bold' => true, 'align' => 'right'],
        'sum' => ['top' => '101010', 'bold' => true, 'align' => 'right'], 'suml' => ['top' => '101010', 'bold' => true],
        'top' => ['bold' => true, 'valign' => 'top'], 'para' => ['wrap' => true, 'valign' => 'top'],
    ];

    public static function make(array $r, string $for, string $by): string
    {
        $x = new Xlsx("Meriity team report, {$r['label']}", $by, self::LOOKS);
        self::summary($x, $r, $for, $by);
        if ($r['health']) {
            self::projects($x, $r);
        }
        self::groups($x, $r);
        self::tasks($x, $r);
        self::requests($x, $r);
        self::about($x, $r);

        return $x->output();
    }

    private static function heads(array $names, array $right = []): array
    {
        return array_map(fn ($n) => [$n, in_array($n, $right, true) ? 'thr' : 'th'], $names);
    }

    private static function summary(Xlsx $x, array $r, string $for, string $by): void
    {
        $n = $r['numbers'];
        $rows = [
            [['Team performance report', 'title']],
            [[$r['label'].'. '.$for.'. Made on '.Dates::now()->format('j F Y, g:i a')." by $by. For internal use.", 'sub']],
            [],
            [[$r['headline'], 'key'], [null, 'key'], [null, 'key'], [null, 'key']],
            [],
            [['Scorecard', 'h2']],
            self::heads(['Measure', 'This period', 'Period before', 'Change'], ['This period', 'Period before', 'Change']),
        ];
        foreach (Report::scorecard($r) as $s) {
            $cell = fn ($v, $look) => $v === null ? ['–', $look] : ($s['kind'] === 'percent' ? [$v / 100, $look.'pct'] : [$s['kind'] === 'time' ? Report::time($v) : $v, $look]);
            $rows[] = [[$s['name'], 'text'], $cell($s['now'], 'big'), [$cell($s['before'], 'soft')[0], $s['before'] !== null && $s['kind'] === 'percent' ? 'softpct' : 'soft'], [$s['change'], ['good' => 'goodr', 'bad' => 'badr'][$s['tone']] ?? 'num']];
        }
        array_push($rows, [], [['Right now', 'h2']], self::heads(['Measure', 'Tasks', '', ''], ['Tasks']));
        foreach (['Open' => $n['open'], 'Overdue' => $n['overdue'], 'Blocked' => $n['blocked'], 'Waiting for a client to approve' => $n['approvals_waiting']] as $name => $v) {
            $rows[] = [[$name, 'text'], [$v, $name === 'Overdue' && $v ? 'badr' : 'big'], [null, 'text'], [null, 'text']];
        }
        array_push($rows, [], [['Decisions and actions needed', 'h2']]);
        if ($r['actions']) {
            $rows[] = self::heads(['What', 'Why', 'Project', 'Who']);
            foreach (array_slice($r['actions'], 0, 25) as $a) {
                $rows[] = [[$a['title'], 'name'], [$a['why'], 'text'], [$a['project'], 'text'], [$a['who'] ?? 'Needs someone', $a['who'] ? 'text' : 'risk']];
            }
            if (count($r['actions']) > 25) {
                $rows[] = [['The 25 most pressing of '.count($r['actions']).'.', 'sub']];
            }
        } else {
            $rows[] = ['Nothing is overdue, blocked, waiting for a client or without a person.'];
        }
        $o = ['widths' => [40, 24, 24, 24, 3, 11, 11, 11, 11, 11, 11], 'merge' => ['A4:D4'], 'heights' => [1 => 28, 4 => 44], 'tab' => 'FB4B51', 'wide' => true];
        if ($r['trend'] && $n['done']) {
            // The figures behind the chart sit under it, so it can be checked and changed.
            foreach ($r['trend'] as $i => [$label, $value]) {
                $at = 23 + $i;
                while (count($rows) <= $at) {
                    $rows[] = [];
                }
                $rows[$at] = array_replace(array_fill(0, 7, null), $rows[$at], [5 => [$label, 'text'], 6 => [$value, 'num']]);
            }
            $rows[22] = array_replace(array_fill(0, 7, null), $rows[22] ?? [], [5 => ['Period', 'th'], 6 => ['Finished', 'thr']]);
            $o['chart'] = ['title' => 'Tasks finished, '.$r['label'], 'sheet' => 'Summary', 'first' => 24, 'last' => 23 + count($r['trend']), 'label' => 5, 'value' => 6, 'rows' => $r['trend'], 'at' => [5, 5, 11, 21]];
        }
        foreach ($rows as $i => $row) {
            $last = $row ? max(array_keys($row)) : -1;
            $rows[$i] = $last < 0 ? [] : array_replace(array_fill(0, $last + 1, null), $row);
        }
        $x->sheet('Summary', $rows, $o);
    }

    private static function projects(Xlsx $x, array $r): void
    {
        $cols = ['Project', 'Client', 'Manager', 'Status', 'Health', 'Why', 'Progress', 'Tasks done', 'All tasks', 'Finished in period', 'Overdue', 'Blocked', 'Due'];
        $rows = [self::heads($cols, ['Progress', 'Tasks done', 'All tasks', 'Finished in period', 'Overdue', 'Blocked', 'Due'])];
        foreach ($r['health'] as $i => $p) {
            $at = $i + 2;
            $rows[] = [[$p['name'], 'name'], [$p['client'] ?? 'Internal', 'text'], [$p['manager'], 'text'], [$p['label'], $p['level']], [$p['score'], 'left'], [$p['level'] === 'good' ? null : $p['why'], 'text'],
                [['f' => "IF(I$at=0,0,H$at/I$at)", 'v' => $p['tasks'] ? $p['done'] / $p['tasks'] : 0], 'pct'], [$p['done'], 'num'], [$p['tasks'], 'num'], [$p['finished'], 'num'], [$p['overdue'], $p['overdue'] ? 'badr' : 'num'], [$p['blocked'], 'num'], [Xlsx::date($p['due']), 'dater']];
        }
        $x->sheet('Projects', $rows, ['widths' => [28, 22, 22, 17, 9, 38, 11, 9, 9, 11, 10, 10, 14], 'freeze' => 1, 'heights' => [1 => 32], 'table' => [1, $cols], 'wide' => true]);
    }

    /** People, kinds of work, and projects: the same columns, each with a total that adds itself up. */
    private static function groups(Xlsx $x, array $r): void
    {
        foreach (['People' => ['Person', $r['people']], 'Kinds of work' => ['Kind of work', array_column($r['categories'], 'name') === ['No category'] ? [] : $r['categories']], 'By project' => ['Project', $r['projects']]] as $sheet => [$head, $list]) {
            if (! $list) {
                continue;
            }
            $end = count($list) + 1;
            $rows = [self::heads([$head, 'Finished', 'Share', 'On time', 'Hours'], ['Finished', 'Share', 'On time', 'Hours'])];
            foreach ($list as $i => $g) {
                $rows[] = [[$g['name'], 'name'], [$g['done'], 'num'], [['f' => 'B'.($i + 2)."/SUM(B\$2:B\$$end)", 'v' => $g['done'] / max(1, array_sum(array_column($list, 'done')))], 'pct'], $g['on_time'] === null ? ['–', 'num'] : [$g['on_time'] / 100, 'pct'], [$g['hours'], 'num']];
            }
            $rows[] = [['Total', 'suml'], [['f' => "SUM(B2:B$end)", 'v' => array_sum(array_column($list, 'done'))], 'sum'], [null, 'sum'], [null, 'sum'], [['f' => "SUM(E2:E$end)", 'v' => array_sum(array_column($list, 'hours'))], 'sum']];
            $x->sheet($sheet, $rows, ['widths' => [36, 12, 12, 12, 12], 'freeze' => 1, 'heights' => [1 => 22],
                'chart' => ['title' => 'Tasks finished', 'sheet' => $sheet, 'first' => 2, 'last' => min($end, 13), 'label' => 0, 'value' => 1, 'rows' => array_map(fn ($g) => [$g['name'], $g['done']], array_slice($list, 0, 12)), 'at' => [6, 1, 15, 18]]]);
        }
    }

    private static function tasks(Xlsx $x, array $r): void
    {
        $cols = ['Task', 'Title', 'Project', 'Client', 'Person', 'Status', 'Priority', 'Kind of work', 'Service', 'Due', 'Finished', 'On time', 'Estimate (hours)', 'Spent (hours)', 'Blocked by'];
        $rows = [self::heads($cols, ['Estimate (hours)', 'Spent (hours)'])];
        $links = [];
        foreach ([...$r['done'], ...$r['open']] as $t) {
            $links['A'.(count($rows) + 1)] = route('tasks.show', $t['id']);
            $rows[] = [[$t['ref'], 'link'], [$t['title'], 'text'], [$t['project'], 'text'], [$t['client'] ?? 'Internal', 'text'], [$t['person'] ?? 'Nobody', $t['person'] ? 'text' : 'risk'], [config("teams.task_statuses.{$t['status']}"), 'text'], [config("teams.priorities.{$t['priority']}"), $t['priority'] === 0 ? 'risk' : 'text'],
                [$t['category'] ? config("teams.categories.{$t['category']}") : null, 'text'], [config("teams.services.{$t['service']}.label"), 'text'], [Xlsx::date($t['due']), ! $t['done'] && $t['late'] ? 'latedate' : 'date'], [Xlsx::date($t['done']), 'date'],
                $t['done'] ? ($t['due'] ? [$t['late'] ? 'Late' : 'On time', $t['late'] ? 'risk' : 'good'] : ['No due date', 'text']) : [$t['late'] ? 'Overdue' : null, 'risk'], [$t['estimate'], 'num'], [$t['hours'], 'num'], [$t['why'], 'indent']];
        }
        $x->sheet('Tasks', count($rows) > 1 ? $rows : [...$rows, ['No finished or open tasks.']], ['widths' => [12, 44, 24, 22, 20, 18, 11, 16, 36, 14, 14, 13, 11, 11, 28], 'freeze' => 1, 'heights' => [1 => 32], 'links' => $links, 'wide' => true] + (count($rows) > 1 ? ['table' => [1, $cols]] : []));
    }

    private static function requests(Xlsx $x, array $r): void
    {
        if (! $r['requests']) {
            return;
        }
        $cols = ['Request', 'Title', 'Client', 'Project', 'Type', 'Severity', 'Status', 'Owner', 'Received', 'Resolved', 'Hours to resolve'];
        $rows = [self::heads($cols, ['Hours to resolve'])];
        $links = [];
        foreach ($r['requests'] as $i) {
            $links['A'.(count($rows) + 1)] = route('issues.show', $i['id']);
            $rows[] = [[$i['ref'], 'link'], [$i['title'], 'text'], [$i['client'], 'text'], [$i['project'], 'text'], [config("teams.issue_types.{$i['type']}"), 'text'], [config("teams.priorities.{$i['severity']}"), $i['severity'] === 0 ? 'risk' : 'text'], [config("teams.issue_statuses.{$i['status']}"), 'text'], [$i['person'] ?? 'Nobody', 'text'], [Xlsx::date($i['received']), 'date'], [Xlsx::date($i['done']), 'date'], [$i['hours'], 'num']];
        }
        $x->sheet('Requests', $rows, ['widths' => [16, 44, 24, 24, 24, 11, 20, 20, 14, 14, 11], 'freeze' => 1, 'heights' => [1 => 32], 'links' => $links, 'table' => [1, $cols], 'wide' => true]);
    }

    private static function about(Xlsx $x, array $r): void
    {
        $rows = [[['How this is counted', 'title']], []];
        foreach (Report::notes($r) as $k => $v) {
            $rows[] = [[$k, 'top'], [$v, 'para']];
        }
        $rows[] = [['Tasks sheet', 'top'], ['Finished in the period, then everything still open. Use the arrows in the heading row to filter. A task number opens the task.', 'para']];
        $x->sheet('About', $rows, ['widths' => [28, 100], 'heights' => [1 => 28] + array_fill(3, count($rows) - 2, 32)]);
    }
}
