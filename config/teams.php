<?php

/*
 * Meriity Teams: roles, workflow stages and the lists people pick from.
 * Keys are stored in the database, so change labels freely but don't rename a key that is already in use.
 */
return [
    // Needed once, at /setup, to create the first owner. Blank it afterwards.
    'setup_key' => env('TEAMS_SETUP_KEY', ''),

    // Dates and times are stored in UTC and shown in this time zone. It also decides what "due today" means.
    'timezone' => env('TEAMS_TIMEZONE', 'Asia/Kolkata'),

    // The clocks on My day, Overview and in the menu under your initials. For looking at only: dates follow the zone above.
    'clocks' => ['India' => 'Asia/Kolkata', 'Melbourne' => 'Australia/Melbourne'],

    // Client sign-in. While this is false, client accounts are refused and clients are told nothing.
    'client_portal' => (bool) env('TEAMS_CLIENT_PORTAL', true),

    // The morning email: sent once a day from this hour (24-hour clock, team time zone). Days: 1 is Monday, 7 is Sunday.
    'briefing_hour' => (int) env('TEAMS_BRIEFING_HOUR', 9),
    'briefing_days' => array_map('intval', explode(',', (string) env('TEAMS_BRIEFING_DAYS', '1,2,3,4,5,6'))),

    'idle_minutes' => (int) env('TEAMS_IDLE_MINUTES', 240),
    'absolute_hours' => (int) env('TEAMS_ABSOLUTE_HOURS', 14),
    'lockout_attempts' => 5,
    'lockout_minutes' => 15,

    // Largest upload in MB. PHP's upload_max_filesize and post_max_size in hPanel must be at least this.
    'upload_max_mb' => (int) env('TEAMS_UPLOAD_MAX_MB', 10),
    'upload_types' => ['png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'zip', 'mp4', 'mov', 'webm'],

    /*
     * all_projects   sees every project (others see only projects they belong to)
     * manage         creates projects and clients, edits any task it can see, triages client issues
     * assign         creates tasks for other people, edits and reorders tasks, triages issues
     * owners         edits other owners, the master list and the checklists
     * admin          manages the team, sees the security log and the settings page
     */
    'roles' => [
        'owner' => ['label' => 'Owner', 'summary' => 'Everything, including other owners, the master list and the checklists.', 'can' => ['all_projects', 'manage', 'assign', 'admin', 'owners']],
        'admin' => ['label' => 'Admin', 'summary' => 'All projects, clients and team accounts, except owners.', 'can' => ['all_projects', 'manage', 'assign', 'admin']],
        'manager' => ['label' => 'Project manager', 'summary' => 'Creates projects and clients, and runs the projects they belong to.', 'can' => ['manage', 'assign']],
        'lead' => ['label' => 'Team lead', 'summary' => 'Assigns and reviews work in the projects they belong to.', 'can' => ['assign']],
        'employee' => ['label' => 'Employee', 'summary' => 'Works on tasks in the projects they belong to.', 'can' => []],
        'client_admin' => ['label' => 'Client admin', 'summary' => 'Sees their company\'s projects, answers approvals and manages their company\'s logins.', 'can' => [], 'client' => true],
        'client_member' => ['label' => 'Client member', 'summary' => 'Sees their company\'s projects, raises requests and answers approvals.', 'can' => [], 'client' => true],
    ],

    'priorities' => [0 => 'Critical', 1 => 'High', 2 => 'Normal', 3 => 'Low'],

    'task_statuses' => [
        'backlog' => 'Backlog',
        'ready' => 'Ready',
        'in_progress' => 'In progress',
        'under_review' => 'Under review',
        'client_review' => 'Client review',
        'changes_requested' => 'Changes requested',
        'blocked' => 'Blocked',
        'completed' => 'Completed',
    ],
    // The board columns with "Add a task": work can start here, but not in review, blocked or done.
    'quick_add' => ['backlog', 'ready', 'in_progress'],

    'blocked_reasons' => [
        'client' => 'Waiting for client',
        'approval' => 'Waiting for internal approval',
        'access' => 'Waiting for access or credentials',
        'technical' => 'Technical dependency',
        'external' => 'External dependency',
    ],

    'categories' => [
        'seo' => 'SEO', 'development' => 'Development', 'design' => 'Design', 'content' => 'Content', 'social' => 'Social media',
        'ads' => 'Paid ads', 'automation' => 'Automation', 'reporting' => 'Reporting', 'other' => 'Other',
    ],

    // One project is one of these. The groups, sub-groups and tasks for each are in the database, under Master list.
    'project_types' => ['recurring' => 'Recurring', 'non_recurring' => 'Non-recurring'],

    // In this order. Each has a checklist, and everything in it has to be ticked before the project moves on.
    'project_phases' => ['onboarding' => 'Onboarding', 'active' => 'Active', 'offboarding' => 'Offboarding', 'closed' => 'Closed'],

    // The phase, unless the project is paused or put away.
    'project_statuses' => ['onboarding' => 'Onboarding', 'active' => 'Active', 'offboarding' => 'Offboarding', 'closed' => 'Closed', 'on_hold' => 'On hold', 'archived' => 'Archived'],

    // What a client sees instead of our working stages.
    'client_task_statuses' => [
        'backlog' => 'Planned', 'ready' => 'Planned', 'in_progress' => 'In progress', 'under_review' => 'In progress',
        'changes_requested' => 'In progress', 'blocked' => 'In progress', 'client_review' => 'Waiting for you', 'completed' => 'Done',
    ],

    'client_issue_statuses' => [
        'new' => 'Received', 'triage' => 'Being looked at', 'needs_info' => 'We need more information', 'accepted' => 'Accepted',
        'in_progress' => 'Being worked on', 'resolved' => 'Resolved', 'declined' => 'Not going ahead',
    ],

    'approval_statuses' => [
        'pending' => 'Waiting for an answer', 'clarify' => 'Need clarification', 'approved' => 'Approved', 'changes' => 'Request changes', 'withdrawn' => 'Withdrawn',
    ],

    // Days that count for daily work: 1 is Monday, 7 is Sunday.
    'work_days' => array_map('intval', explode(',', (string) env('TEAMS_WORK_DAYS', '1,2,3,4,5,6'))),

    // How often a non-recurring task in the master list comes up. For information only.
    'one_off' => ['once' => 'Once', 'as_needed' => 'As needed'],

    'frequencies' => [
        'daily' => ['label' => 'Every working day', 'days' => 1],
        'weekly' => ['label' => 'Every week', 'days' => 7],
        'fortnightly' => ['label' => 'Every two weeks', 'days' => 14],
        'monthly' => ['label' => 'Every month', 'months' => 1],
        'quarterly' => ['label' => 'Every three months', 'months' => 3],
    ],

    // Points for the suggested order in My day. Higher goes first.
    'smart_priority' => [
        'priority' => [0 => 45, 1 => 28, 2 => 14, 3 => 4],
        'due' => [-1 => 34, 0 => 30, 1 => 22, 3 => 14, 7 => 7], // days until due => points
        'blocks_each' => 7, 'blocks_max' => 21,                 // other tasks waiting for this one
        'changes_requested' => 10, 'started' => 6, 'client_issue' => 6, 'key_client' => 8, 'quick' => 3,
    ],

    // Points taken off a project's health score of 100, and where the labels start.
    'health' => [
        'past_due' => 45,
        'urgent_overdue' => 41,
        'overdue' => [1 => 16, 2 => 24, 3 => 41], // number of overdue tasks => points
        'blocked' => [1 => 16, 3 => 24],
        'critical_issue' => [1 => 24, 2 => 41],   // open critical client requests
        'slow_approval' => [1 => 16, 3 => 24],    // approvals waiting longer than slow_approval_days
        'behind' => [20 => 16, 40 => 30],         // time used minus work done, in percentage points
        'slow_approval_days' => 3,
        'watch_below' => 86, 'risk_below' => 60,
    ],

    // Workload: hours assumed for a task with no estimate, and the percentage that counts as high.
    'workload' => ['no_estimate_hours' => 3, 'high' => 80],

    'issue_types' => [
        'bug' => 'Bug', 'change' => 'Change request', 'feature' => 'New request', 'question' => 'Question',
        'scope' => 'Change to agreed scope', 'feedback' => 'Feedback',
    ],

    'issue_statuses' => [
        'new' => 'New', 'triage' => 'In triage', 'needs_info' => 'Needs information', 'accepted' => 'Accepted',
        'in_progress' => 'In progress', 'resolved' => 'Resolved', 'declined' => 'Declined',
    ],
];
