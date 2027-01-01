<?php

namespace App\Services;

/** Independently calculates bounded, explicitly labelled numeric worksheet answers. */
class StructuredNumericAnswerRules
{
    public function __construct(private ExactMathAnswerService $maths) {}

    public function suggest(array $content): ?array
    {
        if (!empty($content['diagrams']) || !empty($content['math'])) return null;
        $text = trim(strtr($content['text'] ?? '', ['−' => '-', '–' => '-']));
        $instruction = trim($content['instructions'] ?? '');
        if ($instruction === '' && $text === "The heights of 40 children were measured.\nHeight h (cm): 105 < h ≤ 115 | 115 < h ≤ 125 | 125 < h ≤ 135 | 135 < h ≤ 145\nFrequency: 5 | 10 | 20 | 5\n(a) State the modal class.\n(b) Calculate an estimate of the mean height of the children.") {
            return $this->groupedSummary([105, 115, 125, 135, 145], [5, 10, 20, 5], 'h', 'cm', true);
        }
        if ($instruction === '' && preg_match('/^1\. Given that -\s*(\d{1,4}) < t ≤ (\d{1,4}), state \(a\) the largest integer value of t\. \(b\) the smallest integer value of t\.$/uD', $text, $bounds)) {
            return $this->result('(a) '.(int) $bounds[2].'; (b) '.(1 - (int) $bounds[1]), 'labelled_numbers', 'The lower endpoint is excluded and the upper endpoint is included.');
        }
        if ($instruction === '' && preg_match('/^Triangle AQR is similar to triangle ABC, with Q on AB and R on AC\. AQ = (\d{1,3}) cm, QB = (\d{1,3}) cm and AR = (\d{1,3}) cm\.\s*\(i\) Calculate the length of RC\.\s*\(ii\) Given that the area of triangle AQR is (\d{1,4}) cm², calculate the area of triangle ABC\.$/uD', $text, $triangle)) {
            [$aq, $qb, $ar, $area] = array_map('intval', array_slice($triangle, 1));
            if (!$aq || !$qb || !$ar || !$area) return null;
            return $this->result('(i) '.$this->fraction($ar * $qb, $aq).' cm; (ii) '.$this->fraction($area * ($aq + $qb) ** 2, $aq ** 2).' cm²', 'labelled_quantities', 'Use the ratio AB/AQ for lengths and its square for areas.');
        }
        $volumes = $this->solidMeasurements($instruction, $text);
        if ($volumes !== null) return $volumes;
        $enumerated = $this->enumeratedProbability($instruction, $text);
        if ($enumerated !== null) return $enumerated;
        $quantity = $this->percentageOrRatio($instruction, $text);
        if ($quantity !== null) return $quantity;
        if (preg_match('/^Find the (mean|median|mode) (?:for|of) the following sets of numbers\.\s*(.+)$/sD', $text, $match)
            && in_array($instruction, ['', '[Mean]', '[Mode]', '[Median]'], true)) {
            $parts = $this->parts($match[2]);
            if (!$parts) return null;
            $answers = [];
            foreach ($parts as $label => $part) {
                $values = preg_split('/,\s*/', $part);
                if (count($values) < 2 || count($values) > 30) return null;
                $scaled = [];
                foreach ($values as $value) {
                    if (!preg_match('/^[+-]?\d{1,4}(?:\.\d{1,3})?$/D', $value)) return null;
                    $rational = $this->maths->rationalResponse($value);
                    if (!$rational || 1000 % $rational[1] !== 0) return null;
                    $scaled[] = $rational[0] * intdiv(1000, $rational[1]);
                }
                sort($scaled);
                $count = count($scaled);
                if ($match[1] === 'mean') $result = $this->fraction(array_sum($scaled), 1000 * $count);
                elseif ($match[1] === 'median') $result = $this->fraction($scaled[intdiv($count - 1, 2)] + $scaled[intdiv($count, 2)], 2000);
                else {
                    $frequencies = array_count_values($scaled);
                    $maximum = max($frequencies);
                    if ($maximum === 1) return null;
                    $modes = array_keys($frequencies, $maximum, true);
                    $result = implode(' and ', array_map(fn ($value) => $this->fraction($value, 1000), $modes));
                }
                $answers[] = '('.$label.') '.$result;
            }
            return $this->result(implode('; ', $answers), 'labelled_numbers', 'Calculate the '.$match[1].' separately for each labelled set.');
        }

        if (in_array($instruction, ['', 'A'], true)
            && preg_match('/^(?:\d+\.\s*)?(?:In a bag, there are|A tin holds|A jar contains) (\d{1,3}) ([a-z]+) (balls|sweets|marbles)(?:, (\d{1,3}) ([a-z]+) \3,)? and (\d{1,3}) ([a-z]+) \3\. One (?:ball|sweet|marble) is (?:chosen at random|taken out at random|picked at random)\. Find the probability that it is: (.+)$/D', $text, $match)) {
            $counts = [$match[2] => (int) $match[1], $match[7] => (int) $match[6]];
            if ($match[4] !== '') $counts[$match[5]] = (int) $match[4];
            if (count($counts) !== ($match[4] !== '' ? 3 : 2) || array_sum($counts) <= 0) return null;
            $parts = $this->parts($match[8]);
            if (!$parts) return null;
            $answers = [];
            foreach ($parts as $label => $part) {
                if (!preg_match('/^(not )?([a-z]+?)(?:s)?$/D', $part, $event)) return null;
                $favourable = $counts[$event[2]] ?? 0;
                if ($event[1] !== '') $favourable = array_sum($counts) - $favourable;
                $answers[] = '('.$label.') '.$this->fraction($favourable, array_sum($counts));
            }
            return $this->result(implode('; ', $answers), 'labelled_numbers', 'For each event, divide the number of favourable items by the total number of items.');
        }
        return null;
    }

    private function percentageOrRatio(string $instruction, string $text): ?array
    {
        if ($instruction === 'Percentage Increase and Decrease') {
            $sale = false;
            if (preg_match('/^(Increase|Decrease):\s*(.+)$/D', $text, $match)) {
                $sign = $match[1] === 'Increase' ? 1 : -1;
                $parts = $this->parts($match[2]);
            } elseif (preg_match('/^In a sale, the price of all items decreases by (\d{1,2})%\.\s*(.+)$/D', $text, $match)) {
                $sale = true; $sign = -1; $saleRate = $match[1];
                $parts = $this->parts($match[2]);
            } else return null;
            if (!$parts) return null;
            $answers = [];
            foreach ($parts as $label => $part) {
                if ($sale) {
                    if (!preg_match('/^If the original price of a [a-z ]+ was Rs ([\d ,]+), calculate the sale price$/D', $part, $match)) return null;
                    [$amount, $unit, $rate] = [$match[1], 'Rs', $saleRate];
                } elseif (preg_match('/^Rs ([\d ,]+(?:\.\d{1,3})?) by (\d{1,3}(?:\.\d{1,3})?)%$/D', $part, $match)) {
                    [$amount, $unit, $rate] = [$match[1], 'Rs', $match[2]];
                } elseif (preg_match('/^([\d ,]+(?:\.\d{1,3})?) (kg|g|m|cm|ml|L) by (\d{1,3}(?:\.\d{1,3})?)%$/D', $part, $match)) {
                    [$amount, $unit, $rate] = [$match[1], $match[2], $match[3]];
                } else return null;
                if (!preg_match('/^(?:\d{1,9}|\d{1,3}(?:[ ,]\d{3}){1,2})(?:\.\d{1,3})?$/D', $amount) || ($sign === -1 && (float) $rate > 100)) return null;
                $amount = str_replace([' ', ','], '', $amount);
                $result = $this->maths->suggest(['instructions' => 'Evaluate', 'text' => $amount.'*(100'.($sign > 0 ? '+' : '-').$rate.')/100']);
                if (!isset($result['exact_value'])) return null;
                $value = $result['answer']['final_answer'];
                $answers[] = '('.$label.') '.($unit === 'Rs' ? 'Rs '.$value : $value.' '.$unit);
            }
            return $this->result(implode('; ', $answers), 'labelled_quantities', 'Multiply each starting quantity by the percentage multiplier.');
        }
        if ($instruction === '' && preg_match('/^Three winners of a race shared a prize of Rs (\d{1,6}) in the ratio (\d+): (\d+): (\d+)\. Find: \(a\) the largest share \(b\) the smallest share \(b\) _+$/D', $text, $match)) {
            $shares = array_map('intval', array_slice($match, 2));
            if (min($shares) <= 0) return null;
            $amount = (int) $match[1]; $total = array_sum($shares);
            return $this->result('(a) Rs '.$this->fraction($amount * max($shares), $total).'; (b) Rs '.$this->fraction($amount * min($shares), $total), 'labelled_quantities', 'Divide the total prize according to the sum of the ratio parts.');
        }
        if ($instruction === '' && preg_match('/^A piece of string of length (\d{1,6}) cm is cut into two pieces in the ratio (\d+): (\d+)\. Find: \(a\) the longest piece \(b\) the shortest piece \(b\) _+$/D', $text, $match)) {
            $a = (int) $match[2]; $b = (int) $match[3]; $length = (int) $match[1];
            if (min($a, $b) <= 0) return null;
            return $this->result('(a) '.$this->fraction($length * max($a, $b), $a + $b).' cm; (b) '.$this->fraction($length * min($a, $b), $a + $b).' cm', 'labelled_quantities', 'Divide the length according to the two ratio parts.');
        }
        if ($instruction === 'Inverse Proportion' && preg_match('/^(\d{1,3}) men take (\d{1,3}) days to paint a house\. How long will it take: \(a\) (\d{1,3}) man to do the same job\. \(b\) (\d{1,3}) men to do the same job\. \(b\) _+$/D', $text, $match)) {
            $work = (int) $match[1] * (int) $match[2];
            if (!(int) $match[3] || !(int) $match[4]) return null;
            return $this->result('(a) '.$this->fraction($work, (int) $match[3]).' days; (b) '.$this->fraction($work, (int) $match[4]).' days', 'labelled_quantities', 'Worker-days stay constant. Divide the total by each number of workers.');
        }
        return null;
    }

    private function enumeratedProbability(string $instruction, string $text): ?array
    {
        if ($instruction !== '') return null;
        $withoutReplacement = false;
        $multiply = false;
        if (preg_match('/^A fair spinner has four equal sections labeled (.+?)\. It is spun twice and the two numbers are added\. Draw a possibility diagram to find the probability that the final score is: (.+)$/D', $text, $match)) {
            // The two spins are independent.
        } elseif (preg_match('/^A fair (?:four|five)-sided spinner is numbered (.+?)\. Players spin it twice and (add the two numbers obtained|multiply the two numbers together)\. Draw a possibility diagram to find the probability that the (?:sum|product) is: (.+)$/D', $text, $spinner)) {
            $match = [null, $spinner[1], $spinner[3]];
            $multiply = str_starts_with($spinner[2], 'multiply');
        } elseif (preg_match('/^Five cards are numbered (.+?)\. Two cards are drawn at random without replacement and their numbers are added\. Draw a possibility diagram to find the probability that the sum is: (.+)$/D', $text, $match)) {
            $withoutReplacement = true;
        } else return null;
        $labels = preg_split('/,\s*(?:and\s+)?|\s+and\s+/', $match[1]);
        if (count($labels) < 2 || count($labels) > 10 || array_filter($labels, fn ($label) => !preg_match('/^-?\d{1,3}$/D', $label))) return null;
        $numbers = array_map('intval', $labels);
        $parts = $this->parts($match[2]);
        if (!$parts) return null;
        $outcomes = [];
        foreach ($numbers as $leftIndex => $left) {
            foreach ($numbers as $rightIndex => $right) {
                if ($withoutReplacement && $leftIndex === $rightIndex) continue;
                $outcomes[] = $multiply ? $left * $right : $left + $right;
            }
        }
        $answers = [];
        foreach ($parts as $label => $event) {
            $test = match (true) {
                (bool) preg_match('/^-?\d+$/D', $event) => fn ($value) => $value === (int) $event,
                $event === 'negative' => fn ($value) => $value < 0,
                $event === 'positive' => fn ($value) => $value > 0,
                $event === 'an even number' => fn ($value) => $value % 2 === 0,
                $event === 'an odd number' => fn ($value) => $value % 2 !== 0,
                $event === 'a square number' => fn ($value) => $value >= 0 && (int) sqrt($value) * (int) sqrt($value) === $value,
                (bool) preg_match('/^greater than (\d+)$/D', $event, $threshold) => fn ($value) => $value > (int) $threshold[1],
                (bool) preg_match('/^less than (\d+)$/D', $event, $threshold) => fn ($value) => $value < (int) $threshold[1],
                (bool) preg_match('/^a multiple of ([1-9]\d*)$/D', $event, $threshold) => fn ($value) => $value % (int) $threshold[1] === 0,
                default => null,
            };
            if (!$test) return null;
            $answers[] = '('.$label.') '.$this->fraction(count(array_filter($outcomes, $test)), count($outcomes));
        }
        return $this->result(implode('; ', $answers), 'labelled_numbers', 'Enumerate the ordered outcomes in the possibility diagram and count those satisfying each event.');
    }

    private function solidMeasurements(string $instruction, string $text): ?array
    {
        $sides = '(\d{1,3}(?:\.\d{1,3})?)\s+(mm|cm|m)';
        if ($instruction === 'Find the total surface area and volume of each cuboid.') {
            $parts = $this->parts($text);
            if (!$parts) return null;
            $answers = [];
            foreach ($parts as $label => $part) {
                if (!preg_match('/^'.$sides.'\s*×\s*(\d{1,3}(?:\.\d{1,3})?)\s+\2\s*×\s*(\d{1,3}(?:\.\d{1,3})?)\s+\2$/uD', $part, $match)) return null;
                $pair = $this->solidPair($match[1], $match[3], $match[4], $match[2]);
                if ($pair === null) return null;
                $answers[] = '('.$label.') '.$pair;
            }
            return $this->result(implode('; ', $answers), 'labelled_quantities', 'Find surface area with 2(lw+lh+wh) and volume with lwh for each cuboid.');
        }
        if ($instruction !== '') return null;
        if (preg_match('/^Find the total surface area and volume of a cube with side length '.$sides.'\.$/D', $text, $match)) {
            $pair = $this->solidPair($match[1], $match[1], $match[1], $match[2]);
            return $pair === null ? null : $this->result($pair, 'quantity_pair', 'For a cube, surface area is six times the square of the side and volume is the cube of the side.');
        }
        if (preg_match('/^Find the total surface area and volume of a cube having a length of: (.+)$/D', $text, $match)) {
            $parts = $this->parts($match[1]);
            if (!$parts) return null;
            $answers = [];
            foreach ($parts as $label => $part) {
                if (!preg_match('/^'.$sides.'$/D', $part, $match)) return null;
                $pair = $this->solidPair($match[1], $match[1], $match[1], $match[2]);
                if ($pair === null) return null;
                $answers[] = '('.$label.') '.$pair;
            }
            return $this->result(implode('; ', $answers), 'labelled_quantities', 'For each cube, calculate 6s² and s³.');
        }
        if (preg_match('/^A cube has a total surface area of (\d{1,6}) (mm|cm|m)²\. Find \(a\) the area of one face of the cube and \(b\) the length of the cube\.$/uD', $text, $match)) {
            $area = (int) $match[1];
            if ($area % 6 !== 0) return null;
            $face = intdiv($area, 6);
            $side = (int) sqrt($face);
            if ($side ** 2 !== $face) return null;
            return $this->result('(a) '.$face.' '.$match[2].'²; (b) '.$side.' '.$match[2], 'labelled_quantities', 'Divide total surface area by six, then find the square root of one face area.');
        }
        return null;
    }

    private function solidPair(string $length, string $width, string $height, string $unit): ?string
    {
        $surface = $this->maths->suggest(['instructions' => 'Evaluate', 'text' => "2*($length*$width+$length*$height+$width*$height)"]);
        $volume = $this->maths->suggest(['instructions' => 'Evaluate', 'text' => "$length*$width*$height"]);
        if (!isset($surface['exact_value'], $volume['exact_value'])) return null;
        return $surface['answer']['final_answer'].' '.$unit.'², '.$volume['answer']['final_answer'].' '.$unit.'³';
    }

    public function canonical(string $text, string $form = 'labelled_numbers'): ?array
    {
        $parts = $this->parts($text);
        if (!$parts) return null;
        $result = [];
        foreach ($parts as $label => $part) {
            if ($form === 'labelled_counts') $part = preg_replace('/\s+cubes?$/iD', '', $part);
            if ($form === 'labelled_ratios') $part = str_replace(':', '/', $part);
            $values = [];
            foreach (preg_split('/\s+(?:and|or)\s+|,\s*/i', $part) as $value) {
                $pair = $this->maths->rationalResponse($value);
                if ($pair === null) return null;
                $values[] = $pair;
            }
            sort($values);
            if (count($values) !== count(array_unique(array_map(fn ($value) => implode('/', $value), $values)))) return null;
            $result[$label] = $values;
        }
        ksort($result);
        return $result;
    }

    public function quantities(string $text, bool $labelled): ?array
    {
        $text = preg_replace_callback('/(?<!\d)\d{1,3}(?:,\d{3})+(?!\d)/', fn ($match) => str_replace(',', '', $match[0]), $text);
        $text = preg_replace('/\\\\(?:text|mathrm)\{(mm|cm|m|Rs|kg|g|L|ml)\}/', '$1', $text);
        $text = preg_replace('/\^\{?([23])\}?/', '^$1', $text);
        $text = strtr($text, ['^2' => '²', '^3' => '³']);
        $parts = $labelled ? $this->parts($text) : ['a' => trim($text)];
        if (!$parts) return null;
        $result = [];
        foreach ($parts as $label => $part) {
            $values = [];
            foreach (preg_split('/\s*[,;]\s*/', $part) as $value) {
                if (preg_match('/^Rs\s+(.+)$/iD', $value, $match)) [$unit, $number] = ['Rs', $match[1]];
                elseif (preg_match('/^(.+?)\s*(mm|cm|m|kg|g|L|ml|days?)(²|³)?$/iuD', $value, $match)) [$unit, $number] = [strtr(strtolower($match[2]), ['day' => 'days']).($match[3] ?? ''), $match[1]];
                else return null;
                $pair = $this->maths->rationalResponse($number);
                if ($pair === null || isset($values[$unit])) return null;
                $values[$unit] = $pair;
            }
            ksort($values);
            $result[$label] = $values;
        }
        ksort($result);
        return $result;
    }

    public function frequencySummary(int $firstScore, array $frequencies): array
    {
        $values = [];
        foreach ($frequencies as $index => $frequency) {
            $values = [...$values, ...array_fill(0, $frequency, $firstScore + $index)];
        }
        $count = count($values);
        $mode = $firstScore + array_search(max($frequencies), $frequencies, true);
        $mean = $this->fraction(array_sum($values), $count);
        $median = $this->fraction($values[intdiv($count - 1, 2)] + $values[intdiv($count, 2)], 2);
        $answer = 'Mode '.$mode.'; mean '.$mean.'; median '.$median;
        return $this->result($answer, 'statistics_summary', 'Use the highest frequency for the mode, divide the weighted total by the number of observations for the mean, and locate the middle observation(s) for the median.');
    }

    public function compareSummary(string $actual, string $expected): ?bool
    {
        $target = $this->summary($expected);
        $response = $this->summary($actual);
        if (!$target || !$response) return null;
        foreach (['mode', 'median'] as $label) {
            if (count($response[$label]) !== 1 || $response[$label][0] !== $target[$label][0]) return false;
        }
        $mean = $target['mean'][0];
        // Existing answer keys include a two-decimal approximation for recurring means.
        $rounded = $this->maths->rationalResponse(number_format($mean[0] / $mean[1], 2, '.', ''));
        if (count($response['mean']) === 2) return $response['mean'][0] === $mean && $response['mean'][1] === $rounded;
        return $response['mean'][0] === $mean || $response['mean'][0] === $rounded;
    }

    public function compareMeasurements(string $response, string $expected, bool $approximate = true): ?bool
    {
        $target = $this->measurements($expected);
        $actual = $this->measurements($response);
        if (!$target || !$actual) return null;
        if (array_keys($target) !== array_keys($actual)) return false;
        foreach ($target as $label => [$value, $unit]) {
            if (!$this->maths->matchesFinalAnswer(implode(' ', $actual[$label]), [
                'final_answer' => $value, 'answer_form' => $approximate ? 'approximate_numeric' : 'equivalent_numeric', 'unit' => $unit,
            ])) return false;
        }
        return true;
    }

    private function measurements(string $text): ?array
    {
        $text = str_replace(['\\approx', '\\text{cm}', '\\mathrm{cm}'], ['≈', 'cm', 'cm'], trim($text));
        $result = [];
        foreach (preg_split('/\s*[,;]\s*/', $text) as $part) {
            if (!preg_match('/^(?:\(i{1,3}\)\s*)?([a-zA-Z]{1,2})\s*(?:=|≈)\s*([\d.]+)\s*(cm|mm|m)$/uD', $part, $match)) return null;
            if (isset($result[$match[1]])) return null;
            $result[$match[1]] = [$match[2], $match[3]];
        }
        ksort($result);
        return $result;
    }

    private function summary(string $text): ?array
    {
        $text = str_replace(['\\approx', '\\text{mode}', '\\text{mean}', '\\text{median}'], ['≈', 'mode', 'mean', 'median'], $text);
        $parts = preg_split('/\b(mode|mean|median)\b\s*[:=]?\s*/i', trim($text), -1, PREG_SPLIT_DELIM_CAPTURE);
        if (count($parts) !== 7 || trim(array_shift($parts)) !== '') return null;
        $result = [];
        for ($index = 0; $index < count($parts); $index += 2) {
            $label = strtolower($parts[$index]);
            if (isset($result[$label])) return null;
            $values = preg_split('/\s*≈\s*/u', rtrim(trim($parts[$index + 1]), ',; '));
            if (count($values) > 2) return null;
            foreach ($values as $value) {
                $pair = $this->maths->rationalResponse($value);
                if ($pair === null) return null;
                $result[$label][] = $pair;
            }
        }
        return $result;
    }

    private function parts(string $text): ?array
    {
        $text = trim($text);
        if (strlen($text) > 1500 || !preg_match('/^\((?:[a-h]|i{1,3}|iv)\)\s*/D', $text)) return null;
        $tokens = preg_split('/\(([a-h]|i{1,3}|iv)\)\s*/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        array_shift($tokens);
        $parts = [];
        for ($index = 0; $index < count($tokens); $index += 2) {
            $label = $tokens[$index];
            $value = rtrim(trim($tokens[$index + 1] ?? ''), ' ,;.');
            if ($value === '' || isset($parts[$label])) return null;
            $parts[$label] = $value;
        }
        return $parts;
    }

    private function fraction(int $numerator, int $denominator): string
    {
        $gcd = BoundedPolynomial::gcd($numerator, $denominator);
        $numerator = intdiv($numerator, $gcd);
        $denominator = intdiv($denominator, $gcd);
        return $denominator === 1 ? (string) $numerator : $numerator.'/'.$denominator;
    }

    public function groupedSummary(array $bounds, array $frequencies, string $variable, string $unit, bool $lowerOpen): array
    {
        $weightedTwice = 0;
        foreach ($frequencies as $index => $frequency) $weightedTwice += ($bounds[$index]+$bounds[$index+1])*$frequency;
        $modal = array_search(max($frequencies), $frequencies, true);
        $class = $bounds[$modal].($lowerOpen ? ' < ' : ' ≤ ').$variable.($lowerOpen ? ' ≤ ' : ' < ').$bounds[$modal+1];
        $mean = $this->fraction($weightedTwice, 2*array_sum($frequencies));
        return $this->result('(a) '.$class.'; (b) '.$mean.' '.$unit, 'grouped_statistics', 'Find the most frequent class, then divide the frequency-weighted midpoint sum by the total frequency.');
    }

    private function result(string $answer, string $form, string $working): array
    {
        return ['supported' => true, 'generator' => 'local-labelled-numbers-v1', 'answer' => [
            'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => [$working.' '.$answer.'.'],
            'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => $form, 'unit' => null, 'rubric' => [],
        ]];
    }
}
