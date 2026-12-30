<?php

namespace App\Support;

/** Example lines for "How to write this". The names are invented, never real people or projects. */
class NotesHelp
{
    public const PROJECTS = ['Green Cafe', 'City Dental'];

    public const PEOPLE = ['Asha', 'Rahul'];

    /** @return array{format: string, examples: array<int, string>} */
    public static function for(bool $assigns): array
    {
        return $assigns ? ['format' => 'Project: Person to do something by date, priority', 'examples' => [
            'Green Cafe: Asha to check the menu by Friday, urgent',
            'Ask Rahul to send the City Dental report tomorrow',
            'Update the Green Cafe home page for Asha by Monday',
            'Fix the footer on City Dental @Rahul 3 hours',
        ]] : ['format' => 'Project: what to do by date, priority', 'examples' => [
            'Green Cafe: check the menu by Friday, urgent',
            'Send the City Dental report tomorrow',
            'Fix the Green Cafe footer, 3 hours, no rush',
        ]];
    }
}
