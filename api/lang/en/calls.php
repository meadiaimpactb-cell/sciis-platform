<?php

declare(strict_types=1);

/** CALL — the call desk: readings of the application, reasons, texts of the messages, sheet headings. */
return [
    'row' => 'row :n of the file',

    'fields' => [
        'name' => 'Organisation', 'licence_no' => 'Licence number', 'founded_on' => 'Founded on', 'region' => 'Region', 'city' => 'City',
        'entity_type' => 'Type of organisation', 'sector' => 'Sector', 'contact_name' => 'Contact person', 'contact_role' => 'Role of the contact', 'phone' => 'Mobile',
        'email' => 'Email', 'team' => 'Team', 'ownership' => 'Asset ownership', 'asset_types' => 'Asset types', 'asset_count' => 'Number of assets',
        'total_value' => 'Estimated value of all assets', 'description' => 'Description of the properties', 'liquidity' => 'Liquidity and readiness to take part',
        'utilisation' => 'Current use', 'top_asset' => 'Main asset to develop', 'goals' => 'What they hope for', 'team_commitment' => 'Provides a team of two',
        'data_commitment' => 'Provides data and attends', 'reason' => 'Why they are a fit',
        // the two halves of “Liquidity and readiness to take part”, asked one by one when an opportunity is added by hand
        'solvency' => 'Financial capacity', 'partnership' => 'Readiness to partner with an investor',
    ],

    // where an opportunity came from: the programme's applications, the team itself, or a request on the site
    'origins' => ['file' => 'Social housing', 'manual' => 'Internal team', 'site' => 'Requested on the site'],
    'outcomes' => ['info' => 'Needs more information', 'ready' => 'Ready for investment'],

    'flags' => [
        'site' => 'The organisation asked for this call on the site. Best time: :time. It typed the answers filled in below itself, so confirm them during the call.',
        'duplicate' => 'This organisation is registered more than once: :names. Call once and confirm which application is right.',
        'same_phone' => 'The same mobile number is registered for another organisation: :names. Confirm who you are speaking to.',
        'phone' => 'The registered mobile number is not valid. Start with email: :email',
        'no_phone' => 'There is no valid mobile number or email for this organisation. Add them under “Edit the opportunity”.',
        'no_asset' => 'The application shows no available asset. Find out what they have before the other questions.',
        'unfinished' => 'There seems to be an unfinished building. Ask for the share completed, the cost to finish and the contractor’s quote.',
        'waqf' => 'The asset may be an endowment (waqf). Ask about the founder’s condition and the nazir’s approval.',
        'many_assets' => 'They have more than one asset (:count). Ask them to choose one to begin with.',
        'short_liquidity' => 'They answered “:answer” to a question with two parts: liquidity and readiness to partner. Ask about each on its own.',
        'no_value' => 'No clear value is given for the asset.',
        'reserved' => 'They had reservations about providing the team or the data. Explain what is needed before the questions.',
    ],

    'application' => [
        'asset' => 'Asset available', 'value' => 'Value of assets: :value', 'commercial' => 'Commercial location or activity', 'partnership' => 'Open to partnership',
        'market' => 'Main market', 'uplift' => 'Room for better use', 'commitment' => 'Committed to the team and data',
        'no_asset' => 'No available asset shown', 'no_value' => 'Value not clear', 'no_partnership' => 'Did not say they accept a partnership',
        'no_commitment' => 'Reservations about the team or data',
    ],

    'reasons' => [
        'from_site' => 'The organisation typed its answers on the site; no call has confirmed them yet',
        'not_called' => 'No call answers recorded yet',
        'amount' => 'Asks for SAR :amount',
        'income' => 'Income based on: :basis',
        'beneficiaries' => 'Beneficiaries: :who',
        'missing' => '{1} one answer missing|[2,*] :count answers missing',
        'no_consent' => 'Consent to share not recorded',
        'no_documents' => 'No ready documents recorded',
    ],

    'verdicts' => [
        'idle' => 'Questions not started',
        'blocked' => 'Stopped: there is a blocker',
        'missing' => '{1} Incomplete: one answer|[2,*] Incomplete: :count answers',
        'ready' => 'Ready for matching',
        'weak' => 'Needs more work before matching',
    ],

    'export' => [
        'title' => 'Council calls', 'priority' => 'Priority', 'status' => 'Status', 'next_on' => 'Next follow-up', 'attempts' => 'Call attempts',
        'worked_by' => 'Last worked on by', 'verdict' => 'Result', 'readiness' => 'Readiness %', 'feasibility' => 'Feasibility %', 'impact' => 'Impact %',
        'score' => 'Score after the call', 'application_score' => 'Application score', 'blockers' => 'Blockers', 'notes' => 'Notes',
        'source' => 'Source of the opportunity', 'classification' => 'Classification', 'exceptional' => 'Exceptional opportunity', 'account_manager' => 'Dedicated account manager',
        'meeting_notes' => 'Meeting notes', 'todo' => 'Quick note', 'yes' => 'Yes',
    ],

    'attributes' => [
        'file' => 'file', 'status' => 'call status', 'next_on' => 'follow-up date', 'notes' => 'notes', 'answers' => 'answers',
        'outcome' => 'classification', 'exceptional' => 'exceptional opportunity', 'account_manager' => 'dedicated account manager', 'meeting_notes' => 'meeting notes',
        'todo' => 'quick note',
        'sections' => 'sections', 'sections.*.title' => 'section title', 'sections.*.note' => 'section note', 'sections.*.axis' => 'section axis',
        'sections.*.questions' => 'section questions', 'sections.*.questions.*.text' => 'question text', 'sections.*.questions.*.note' => 'question note',
        'sections.*.questions.*.type' => 'answer type', 'sections.*.questions.*.options' => 'question options',
        'sections.*.questions.*.options.*.label' => 'option text', 'sections.*.questions.*.options.*.points' => 'option points',
        'sections.*.questions.*.show.options' => 'options of the display condition', 'statuses' => 'call statuses', 'statuses.*.label' => 'status name',
        'weights' => 'score weights', 'ready_at' => 'readiness threshold', 'application_weights' => 'application score weights',
        'texts.intro' => 'opening words', 'texts.promise' => 'reassurance line', 'texts.closing' => 'closing words', 'texts.follow_up' => 'follow-up message',
        'texts.summary_title' => 'investor summary title', 'texts.summary_note' => 'investor summary note',
        'faq' => 'expected questions', 'faq.*.question' => 'expected question', 'faq.*.answer' => 'answer',
    ],

    'errors' => [
        'question' => 'This question is no longer in the guide. Refresh the page to see the new version.',
        'answer' => 'The answer to “:question” is not valid. Check it, or refresh the page if the guide has changed.',
        'options' => 'The question “:question” needs at least one option, each with its own code.',
        'required_options' => 'The question “:question” is scored from its required options. Mark at least one option as required.',
        'condition' => 'The display condition of “:question” points to a question or option that does not exist.',
        'system_question' => 'Matching or the messages depend on “:question”. You can reword it or switch it off, but not delete it, change its answer type or remove its key options.',
        'axis' => 'Each axis (readiness, feasibility, impact) needs at least one scored question.',
        'weights' => 'The weights must add up to 100.',
        'statuses' => 'A status in use cannot be deleted, nor can the first and completed statuses.',
        'unreadable' => 'The file could not be read. Check that it is not damaged, then upload it again.',
        'too_many' => 'The file is larger than allowed: :max organisations per file.',
        'no_rows' => 'We found no organisation with a name in the file.',
        'not_the_tool' => 'This page is not the call guide file, so it has no organisations in it.',
        'headings' => 'We did not recognise the columns of the file. Download the template and use its headings as they are.',
        'not_a_backup' => 'This file is not a backup of the call guide.',
        'no_match' => 'No organisations match this backup. Import the organisations file first, then try again.',
    ],

    // «Request a call» on the site
    'request' => [
        'attributes' => [
            'name' => 'organisation name', 'contact_name' => 'your name', 'phone' => 'mobile number', 'email' => 'email', 'sector' => 'sector', 'consent' => 'consent',
            'about' => 'about the asset or project', 'best_time' => 'best time', 'answers' => 'asset details',
            'reg' => 'region of the asset', 'stage' => 'state of the asset', 'type' => 'type of cooperation', 'amt' => 'amount needed',
        ],
        'sectors' => [
            'social' => 'Social and development', 'religious' => 'Religious', 'education' => 'Education', 'health' => 'Health', 'endowment' => 'Endowment and grant-making',
            'housing' => 'Housing', 'environment' => 'Environment', 'economic' => 'Economy and entrepreneurship', 'multiple' => 'Several fields',
        ],
        'times' => ['any' => 'Any time', 'morning' => 'Morning', 'noon' => 'Afternoon', 'evening' => 'Evening'],
        // the guide's original options; one the council adds or renames shows as it wrote it
        'options' => [
            'reg' => [
                'riyadh' => 'Riyadh', 'makkah' => 'Makkah', 'madinah' => 'Madinah', 'qassim' => 'Qassim', 'eastern' => 'Eastern Province', 'asir' => 'Asir', 'tabuk' => 'Tabuk',
                'hail' => 'Hail', 'northern_borders' => 'Northern Borders', 'jazan' => 'Jazan', 'najran' => 'Najran', 'bahah' => 'Al Bahah', 'jouf' => 'Al Jouf',
            ],
            'stage' => [
                'land' => 'Vacant land', 'unfinished' => 'Unfinished building', 'operating' => 'Building leased or in operation', 'idle' => 'Building not in use', 'none' => 'No asset yet',
            ],
            'type' => [
                'lease' => 'Long lease or right of use (BOT)', 'partnership' => 'Partnership in the project and its return', 'loan' => 'Financing to be repaid',
                'grant' => 'Grant or non-repayable support', 'operator' => 'An operator to run the asset', 'sale' => 'Sale of all or part of the asset',
            ],
        ],
    ],
];
