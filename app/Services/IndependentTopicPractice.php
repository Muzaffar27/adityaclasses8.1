<?php

namespace App\Services;

use App\Models\Lesson;

/** Original numeric practice, independently authored and reviewed in the generated bank. */
class IndependentTopicPractice
{
    public const VERSION = 'independent-v1';

    public function pools(): array
    {
        $pools = [];
        $fallback = [];
        foreach (Lesson::with(['subject', 'grade'])->where('is_active', true)->whereNotNull('topic')->orderBy('id')->get() as $lesson) {
            $topic = preg_replace('/^\s*\d+\s*\.\s*/', '', $lesson->topic);
            $subject = $lesson->subject?->name ?? '';
            $rule = match (true) {
                $subject === 'Physics' && TopicWorkOrder::number($lesson->topic) === 1 => 'physics_measurement',
                $subject === 'Physics' && TopicWorkOrder::number($lesson->topic) === 2 => 'physics_motion',
                $subject === 'Chemistry' && TopicWorkOrder::number($lesson->topic) === 1 && $lesson->grade?->name === 'Grade 10' => 'chemistry_states',
                $subject === 'Chemistry' && TopicWorkOrder::number($lesson->topic) === 1 => 'chemistry_air',
                $subject === 'Chemistry' && TopicWorkOrder::number($lesson->topic) === 2 => 'chemistry_atoms',
                $subject === 'Chemistry' && $lesson->grade?->name === 'Grade 9' && $topic === 'Topic 3 (Language of Chemistry)' => 'chemistry_language',
                $subject === 'Mathematics' && str_starts_with(strtolower($topic), 'decimal numbers') => str_contains($topic, '+') ? 'decimal_arithmetic' : 'decimal_multiply_divide',
                $subject === 'Mathematics' && strcasecmp($topic, 'Bodmas') === 0 => 'bodmas',
                $subject === 'Pure Mathematics' && $topic === 'Indices' => 'indices',
                $subject === 'Add Maths' && $topic === 'Factorisation' => 'factorisation',
                $subject === 'Mechanics' && html_entity_decode($topic) === 'Forces & Equilibrium' => 'forces',
                $subject === 'Statistics 2' && $topic === 'Poisson Distribution' => 'poisson',
                in_array($subject, ['Accounts', 'Accounting'], true) && $topic === 'Introduction' => 'accounting_intro',
                $subject === 'Biology' && $topic === 'Blood Circulatory System' => 'circulation',
                $subject === 'Mathematics' && str_starts_with($topic, 'Fractions') => 'fraction_operations',
                in_array($subject, ['Add Maths', 'Pure Mathematics'], true) && in_array($topic, ['Simultaneous Equation', 'Simultaneous Equations'], true) => 'simultaneous_equations',
                in_array($subject, ['Accounts', 'Accounting'], true) && $topic === 'Double Entry' => 'double_entry',
                $subject === 'Statistics 2' && $topic === 'Linear Combination of Random Variables' => 'random_variables',
                $subject === 'Mechanics' && $topic === 'Motion in a Straight Line' => 'straight_line_motion',
                $subject === 'Mathematics' && in_array(html_entity_decode($topic), ['HCF & LCM', 'LCM & HCF'], true) => 'hcf_lcm',
                $subject === 'Pure Mathematics' && $topic === 'Logarithm' => 'logarithm',
                $subject === 'Add Maths' && $topic === 'Surds' => 'surds',
                in_array($subject, ['Accounts', 'Accounting'], true) && $topic === 'Trial Balance' => 'trial_balance',
                $subject === 'Pure Mathematics' && $topic === 'Partial Fraction' => 'partial_fraction',
                $subject === 'Add Maths' && $topic === 'Completing the Squares' => 'completing_square',
                $subject === 'Mathematics' && $topic === 'Binomial Expansion' => 'binomial_expansion',
                in_array($subject, ['Add Maths', 'Pure Mathematics'], true) && in_array($topic, ['Quadratics', 'Quadratic Curve Sketching'], true) => 'quadratics',
                $subject === 'Mathematics' && $topic === 'Factorisation' => 'common_factor',
                $subject === 'Add Maths' && $topic === 'Nature of Roots' => 'nature_roots',
                $subject === 'Mathematics' && $topic === 'Subject of Formula' => 'subject_formula',
                $subject === 'Add Maths' && $topic === 'Long Division' => 'polynomial_division',
                in_array($subject, ['Accounts', 'Accounting'], true) && $topic === 'Adjustments' => 'depreciation',
                $subject === 'Mathematics' && in_array($topic, ['Equation', 'Equations'], true) => 'linear_equation',
                $subject === 'Pure Mathematics' && $topic === 'Binomial Theorem' => 'binomial_theorem',
                $subject === 'Add Maths' && $topic === 'Cubic Equations' => 'cubic_equation',
                $subject === 'Mathematics' && str_starts_with($topic, 'Inequalities') => 'inequality',
                $subject === 'Pure Mathematics' && strcasecmp($topic, 'Equation of circle') === 0 => 'circle_equation',
                $subject === 'Add Maths' && $topic === 'Indices' => 'indices',
                $subject === 'Mathematics' && $topic === 'Percentage' => 'percentage',
                $subject === 'Mathematics' && $topic === "Pythagoras' Theorem" => 'pythagoras',
                $subject === 'Pure Mathematics' && $topic === 'Arithmetic and Geometric progression' => 'progression',
                $subject === 'Add Maths' && strcasecmp($topic, 'Coordinates Geometry') === 0 => 'coordinates',
                $subject === 'Mathematics' && $topic === 'Rates' => 'rates',
                $subject === 'Mathematics' && $topic === 'Indices' => 'indices',
                $subject === 'Add Maths' && $topic === 'Logarithm' => 'logarithm',
                $subject === 'Mathematics' && $topic === 'Ratio' => 'ratio',
                $subject === 'Mathematics' && str_starts_with($topic, 'Simultaneous Equation') => 'simultaneous_equations',
                in_array($subject, ['Pure Mathematics', 'Add Maths'], true) && in_array($topic, ['Function', 'Functions'], true) => 'functions',
                $subject === 'Add Maths' && $topic === 'Binomial Theorem' => 'binomial_theorem',
                $subject === 'Mathematics' && in_array($topic, ['Area', 'Areas'], true) => 'areas',
                $subject === 'Mathematics' && $topic === 'Proportion' => 'proportion',
                $subject === 'Add Maths' && strcasecmp($topic, 'Equation of circle') === 0 => 'circle_equation',
                $subject === 'Add Maths' && $topic === 'Trigonometry' => 'trigonometry',
                $subject === 'Pure Mathematics' && $topic === 'Differentiation' => 'differentiation',
                $subject === 'Mathematics' && $topic === 'Real Numbers' => 'signed_numbers',
                $subject === 'Mathematics' && $topic === 'Trigonometry' && TopicWorkOrder::number($lesson->topic) === 15 => 'trigonometry',
                $subject === 'Mathematics' && $topic === 'Standard Form' => 'standard_form',
                $subject === 'Add Maths' && $topic === 'Arithmetic Progression' => 'arithmetic_progression',
                $subject === 'Mathematics' && $topic === 'Conversion' => 'conversion',
                in_array($subject, ['Accounts', 'Accounting'], true) && $topic === 'Cash Book' => 'cash_book',
                in_array($subject, ['Accounts', 'Accounting'], true) && $topic === 'Income Statement (Simple)' => 'income_statement',
                in_array($subject, ['Accounts', 'Accounting'], true) && $topic === 'Statement of Financial Position (SOFP) [Simple]' => 'financial_position',
                $subject === 'Mathematics' && strcasecmp($topic, 'Coordinates Geometry') === 0 => 'coordinates',
                $subject === 'Mathematics' && $topic === 'Trigonometry' && preg_match('/sine rule.*angle/i', $lesson->title) => 'sine_angle',
                default => null,
            };
            $pool = TopicPractice::pool($lesson->grade_id, $lesson->subject_id, $lesson->topic);
            if (!$rule) {
                $rule = ExtendedTopicPractice::rule($subject, $topic, $lesson->grade?->name ?? '');
                if ($rule) $fallback[$pool] ??= compact('lesson', 'rule');
                continue;
            }
            $pools[$pool] ??= ['lesson' => $lesson, 'rule' => $rule];
        }
        // A later lesson can supply a more specific rule for the same topic.
        return $pools + $fallback;
    }

    public function rows(string $pool, array $entry): array
    {
        $lesson = $entry['lesson'];
        $rule = $entry['rule'];
        $rows = [];
        $parent = hash('sha256', self::VERSION.':'.$pool);
        // Additional deterministic candidates replace rejected drafts without changing reviewed IDs.
        for ($n = 1; $n <= 60; $n++) {
            [$text, $answer, $working] = $this->question($rule, $n);
            $snapshot = ['content' => ['instructions' => '', 'text' => $text], 'answer' => (string) $answer,
                'working' => [$working], 'form' => 'equivalent_numeric', 'lesson' => $lesson->id,
                'topic' => $lesson->topic, 'rule' => 'independent_'.$rule, 'version' => 1];
            $key = self::VERSION;
            $id = hash('sha256', json_encode([$pool, $parent, $key, $snapshot], JSON_THROW_ON_ERROR));
            $rows[$id] = compact('id', 'parent', 'key', 'snapshot') + ['status' => 'pending'];
        }
        return $rows;
    }

    private function question(string $rule, int $n): array
    {
        $extra = ExtendedTopicPractice::question($rule, $n);
        if ($extra !== null) return $extra;
        $science = new ScienceFoundationPracticeQuestions();
        if ($science->supports($rule)) return $science->question($rule, $n);
        $topicOne = new TopicOnePracticeQuestions();
        if ($topicOne->supports($rule)) return $topicOne->question($rule, $n);
        $topicTwo = new TopicTwoPracticeQuestions();
        if ($topicTwo->supports($rule)) return $topicTwo->question($rule, $n);
        $topicThree = new TopicThreePracticeQuestions();
        if ($topicThree->supports($rule)) return $topicThree->question($rule, $n);
        $topicFour = new TopicFourPracticeQuestions();
        if ($topicFour->supports($rule)) return $topicFour->question($rule, $n);
        $topicFive = new TopicFivePracticeQuestions();
        if ($topicFive->supports($rule)) return $topicFive->question($rule, $n);
        $next = new TopicSixToTenPracticeQuestions();
        if ($next->supports($rule)) return $next->question($rule, $n);
        $later = new TopicElevenToFifteenPracticeQuestions();
        if ($later->supports($rule)) return $later->question($rule, $n);
        if ($rule === 'cash_book') {
            $opening = 500 + 37 * $n; $sale = 200 + 13 * $n; $expense = 80 + 7 * $n;
            $debt = 400 + 20 * $n; $discount = 20 + $n; $paid = $debt - $discount;
            return match ($n % 3) {
                0 => ["A trader starts with \$$opening cash, receives \$$sale in cash sales and pays \$$expense cash expenses. Calculate the closing cash balance in dollars.", $opening + $sale - $expense, "$opening + $sale - $expense = ".($opening + $sale - $expense)],
                1 => ["A bank account has an opening debit balance of \$$opening. Cheques of \$$sale are received and \$$expense is paid by bank transfer. Calculate the closing bank balance in dollars.", $opening + $sale - $expense, "$opening + $sale - $expense = ".($opening + $sale - $expense)],
                2 => ["A customer owes \$$debt and pays \$$paid in full settlement. Calculate the discount allowed in dollars.", $discount, "$debt - $paid = $discount"],
            };
        }
        if ($rule === 'income_statement') {
            $sales = 8000 + 173 * $n; $opening = 600 + 11 * $n; $purchases = 3000 + 31 * $n;
            $closing = 700 + 17 * $n; $expenses = 900 + 19 * $n;
            $cost = $opening + $purchases - $closing; $gross = $sales - $cost; $profit = $gross - $expenses;
            $data = "Sales \$$sales, opening inventory \$$opening, purchases \$$purchases, closing inventory \$$closing and expenses \$$expenses.";
            $working = "Cost of sales = $opening + $purchases - $closing = $cost. Gross profit = $sales - $cost = $gross.";
            return match ($n % 3) {
                0 => ["$data Calculate cost of sales in dollars.", $cost, $working],
                1 => ["$data Calculate gross profit in dollars.", $gross, $working],
                2 => ["$data Calculate profit for the year in dollars.", $profit, "$working Profit = $gross - $expenses = $profit."],
            };
        }
        if ($rule === 'financial_position') {
            $equipment = 4000 + 83 * $n; $inventory = 800 + 17 * $n; $receivables = 600 + 11 * $n;
            $bank = 300 + 7 * $n; $loan = 1000 + 19 * $n; $payables = 400 + 9 * $n;
            $current = $inventory + $receivables + $bank; $assets = $equipment + $current; $equity = $assets - $loan - $payables;
            $data = "Equipment \$$equipment, inventory \$$inventory, trade receivables \$$receivables, bank \$$bank, long-term loan \$$loan and trade payables \$$payables.";
            $working = "Current assets = $inventory + $receivables + $bank = $current. Total assets = $equipment + $current = $assets.";
            return match ($n % 3) {
                0 => ["$data Calculate total current assets in dollars.", $current, $working],
                1 => ["$data Calculate total assets in dollars.", $assets, $working],
                2 => ["$data Calculate equity in dollars.", $equity, "$working Equity = $assets - $loan - $payables = $equity."],
            };
        }
        if ($rule === 'coordinates') {
            $x = $n - 15; $y = 2 * $n - 35; $d = 2 + $n % 7; $m = 1 + $n % 5;
            $x2 = $x + 2 * $d; $y2 = $y + 2 * $d * $m;
            return match ($n % 3) {
                0 => ["A($x, $y) and B($x2, $y2). Calculate the gradient of AB.", $m, "Gradient = ($y2 - ($y)) / ($x2 - ($x)) = $m."],
                1 => ["A($x, $y) and B($x2, $y2). Find the x-coordinate of the midpoint of AB.", $x + $d, "Midpoint x = ($x + $x2) / 2 = ".($x + $d).'.'],
                2 => ["A($x, $y) and B($x2, $y2). Find the y-coordinate of the midpoint of AB.", $y + $d * $m, "Midpoint y = ($y + $y2) / 2 = ".($y + $d * $m).'.'],
            };
        }
        // A is acute and b < a, so the specified acute angle B is uniquely determined.
        $angle = 25 + $n % 30; $a = 20 + $n; $b = 10 + $n;
        $ratio = $b * sin(deg2rad($angle)) / $a;
        $answer = number_format(rad2deg(asin($ratio)), 1, '.', '');
        return ["In triangle ABC, BC = $a cm, AC = $b cm and angle BAC = $angle degrees. Angle ABC is acute. Calculate angle ABC to one decimal place in degrees.",
            $answer, "sin B = $b × sin({$angle}°) / $a. B = {$answer}°."];
    }
}
