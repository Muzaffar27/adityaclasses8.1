<?php

namespace App\Services;

class TopicOnePracticeQuestions
{
    public function supports(string $rule): bool
    {
        return in_array($rule, ['decimal_arithmetic', 'decimal_multiply_divide', 'bodmas', 'indices',
            'factorisation', 'forces', 'poisson', 'accounting_intro', 'circulation'], true);
    }

    public function question(string $rule, int $n): array
    {
        return match ($rule) {
            'decimal_arithmetic', 'decimal_multiply_divide' => $this->decimal($n, $rule === 'decimal_arithmetic'),
            'bodmas' => $this->bodmas($n),
            'indices' => $this->indices($n),
            'factorisation' => $this->factorisation($n),
            'forces' => $this->forces($n),
            'poisson' => $this->poisson($n),
            'accounting_intro' => $this->accounting($n),
            'circulation' => $this->circulation($n),
        };
    }

    private function decimal(int $n, bool $allOperations): array
    {
        $a = 103 + 17 * $n;
        $b = 11 + 3 * $n;
        $x = number_format($a / 100, 2, '.', '');
        $y = number_format($b / 10, 1, '.', '');
        $product = number_format($a * $b / 1000, 3, '.', '');
        [$expression, $answer] = match ($n % ($allOperations ? 4 : 2)) {
            0 => ["$x × $y", $product],
            1 => ["$product ÷ $y", $x],
            2 => ["$x + $y", number_format(($a + 10 * $b) / 100, 2, '.', '')],
            3 => ["$y − $x", number_format((10 * $b - $a) / 100, 2, '.', '')],
        };
        return ["Calculate $expression.", $answer, "$expression = $answer."];
    }

    private function bodmas(int $n): array
    {
        $a = $n + 5; $b = 2 + $n % 9; $c = 3 + $n % 5;
        [$expression, $answer, $working] = match ($n % 3) {
            0 => ["$a + $b × $c", $a + $b * $c, "$a + ".($b * $c)],
            1 => ["($a + $b) × $c", ($a + $b) * $c, ($a + $b)." × $c"],
            2 => ["$a × $b − {$c}²", $a * $b - $c ** 2, ($a * $b).' − '.($c ** 2)],
        };
        return ["Calculate $expression using the order of operations.", $answer, "$working = $answer."];
    }

    private function indices(int $n): array
    {
        $a = 2 + $n % 11; $b = 1 + intdiv($n, 3); $c = 2 + $n % 5;
        return match ($n % 3) {
            0 => ["If $a^$b × $a^$c = $a^k, find k.", $b + $c, "k = $b + $c = ".($b + $c).'.'],
            1 => ["If $a^".($b + $c)." ÷ $a^$c = $a^k, find k.", $b, 'Subtract the exponents: '.($b + $c)." − $c = $b."],
            2 => ["If ($a^$b)^$c = $a^k, find k.", $b * $c, "Multiply the exponents: $b × $c = ".($b * $c).'.'],
        };
    }

    private function factorisation(int $n): array
    {
        $a = 1 + $n % 4; $b = 2 + $n; $c = 1 + $n % 7;
        $middle = $a * $c + $b; $constant = $b * $c;
        return ["Factorise {$a}x² + {$middle}x + $constant. One factor is ({$a}x + $b). The other factor is (x + k). Find k.",
            $c, "Expanding ({$a}x + $b)(x + $c) gives {$a}x² + {$middle}x + $constant, so k = $c."];
    }

    private function forces(int $n): array
    {
        $a = 30 + 3 * $n; $b = 5 + $n; $mass = 2 + $n % 9;
        return match ($n % 5) {
            0 => ["Two horizontal forces of $a N east and $b N west act on a particle. Find the magnitude of the resultant in N.", $a - $b, "$a − $b = ".($a - $b).'.'],
            1 => ["A particle is in equilibrium under horizontal forces of $a N east, $b N west and a third westward force. Find the third force in N.", $a - $b, "Westward forces total $a N, so the unknown force is ".($a - $b).'.'],
            2 => ["A $mass kg box rests on a horizontal surface. Take g = 10 m/s². Find the normal contact force in N.", 10 * $mass, "R = mg = $mass × 10 = ".(10 * $mass).'.'],
            3 => ["A block has normal reaction $a N and coefficient of friction 0.4. Find the limiting friction in N.", number_format(0.4 * $a, 1, '.', ''), "F = 0.4 × $a = ".number_format(0.4 * $a, 1, '.', '').'.'],
            4 => ["Two blocks of masses $mass kg and $b kg are connected by a light inextensible string on a smooth horizontal surface. A horizontal force of $a N pulls the first block away from the second. Find their acceleration in m/s² to 3 decimal places.", number_format($a / ($mass + $b), 3, '.', ''), 'Acceleration = resultant external force / total mass = '.number_format($a / ($mass + $b), 3, '.', '').'.'],
        };
    }

    private function poisson(int $n): array
    {
        $lambda = (10 + $n) / 10; $k = $n % 5;
        $term = exp(-$lambda); $sum = $term;
        for ($i = 1; $i <= $k; $i++) {
            $term *= $lambda / $i;
            $sum += $term;
        }
        [$event, $probability, $working] = match ($n % 3) {
            0 => ["P(X = $k)", $term, "Use e^(−$lambda) × $lambda^$k / $k!"],
            1 => ["P(X ≤ $k)", $sum, "Sum P(X = r) for r = 0 through $k"],
            2 => ["P(X > $k)", 1 - $sum, "Subtract P(X ≤ $k) from 1"],
        };
        $answer = number_format($probability, 4, '.', '');
        return ["X has a Poisson distribution with mean $lambda. Find $event to 4 decimal places.", $answer, "$working = $answer."];
    }

    private function accounting(int $n): array
    {
        $cash = 1000 + 29 * $n; $assets = 4000 + 71 * $n; $debts = 800 + 13 * $n;
        $capital = $assets - $debts; $drawings = 100 + 5 * $n;
        return match ($n % 5) {
            0 => ["A business has assets of \$$assets and liabilities of \$$debts. Calculate its capital in dollars.", $capital, "Assets − liabilities = $capital."],
            1 => ["A business has capital of \$$capital and liabilities of \$$debts. Calculate total assets in dollars.", $assets, "Capital + liabilities = $assets."],
            2 => ["A business has assets of \$$assets and capital of \$$capital. Calculate its liabilities in dollars.", $debts, "Assets − capital = $debts."],
            3 => ["A sole trader has capital of \$$capital and withdraws \$$drawings cash for personal use. Assuming no other changes, find the new capital in dollars.", $capital - $drawings, 'Capital − drawings = '.($capital - $drawings).'.'],
            4 => ["A trader has \$$cash cash and buys goods for resale for \$$drawings in cash. Find the cash remaining in dollars.", $cash - $drawings, 'Cash − purchases paid = '.($cash - $drawings).'.'],
        };
    }

    private function circulation(int $n): array
    {
        $facts = [
            ['Which chamber pumps blood into the aorta?', 'Left ventricle', 'Right ventricle', 'Left atrium', 'Right atrium'],
            ['Which chamber pumps blood towards the lungs?', 'Right ventricle', 'Left ventricle', 'Left atrium', 'Right atrium'],
            ['Which chamber receives blood returning from the body?', 'Right atrium', 'Left atrium', 'Right ventricle', 'Left ventricle'],
            ['Which chamber receives blood from the pulmonary veins?', 'Left atrium', 'Right atrium', 'Right ventricle', 'Left ventricle'],
            ['Which vessel carries blood away from the left ventricle?', 'Aorta', 'Vena cava', 'Pulmonary vein', 'Pulmonary artery'],
            ['Which vessel carries blood away from the right ventricle?', 'Pulmonary artery', 'Pulmonary vein', 'Aorta', 'Vena cava'],
            ['Which vessels return oxygenated blood from the lungs?', 'Pulmonary veins', 'Pulmonary arteries', 'Venae cavae', 'Coronary veins'],
            ['Which vessels return blood from the body to the right atrium?', 'Venae cavae', 'Pulmonary veins', 'Pulmonary arteries', 'Aorta'],
            ['What structure separates the left and right sides of the heart?', 'Septum', 'Aorta', 'Capillary', 'Platelet'],
            ['What is the main role of heart valves?', 'Prevent backflow of blood', 'Produce blood cells', 'Carry oxygen', 'Control blood sugar'],
            ['Which part of blood transports most oxygen?', 'Red blood cells', 'Platelets', 'White blood cells', 'Plasma proteins'],
            ['Which protein binds oxygen in red blood cells?', 'Haemoglobin', 'Amylase', 'Insulin', 'Collagen'],
            ['Which blood component helps defend against pathogens?', 'White blood cells', 'Red blood cells', 'Platelets', 'Haemoglobin'],
            ['Which blood component helps form clots?', 'Platelets', 'Red blood cells', 'Lymphocytes', 'Haemoglobin'],
            ['What is the liquid component of blood?', 'Plasma', 'Platelet', 'Haemoglobin', 'Fibrin'],
            ['Which vessels normally carry blood away from the heart?', 'Arteries', 'Veins', 'Capillaries only', 'Lymph vessels'],
            ['Which vessels normally carry blood towards the heart?', 'Veins', 'Arteries', 'Capillaries only', 'Lymph vessels'],
            ['Where does most exchange between blood and tissues occur?', 'Capillaries', 'Aorta', 'Vena cava', 'Heart valves'],
            ['Which feature makes capillaries suitable for diffusion?', 'Walls one cell thick', 'Thick muscular walls', 'Large valves', 'Rigid walls'],
            ['Why are artery walls relatively thick and elastic?', 'To withstand and smooth high blood pressure', 'To produce platelets', 'To absorb food', 'To prevent oxygen binding'],
            ['What helps prevent backflow in many veins?', 'Valves', 'Haemoglobin', 'Alveoli', 'Septum'],
            ['What is pulmonary circulation?', 'Blood flow between heart and lungs', 'Blood flow between heart and kidneys only', 'Movement of air into lungs', 'Movement of lymph only'],
            ['What is systemic circulation?', 'Blood flow between heart and the rest of the body', 'Blood flow between heart and lungs only', 'Movement of food through the gut', 'Movement of air through the trachea'],
            ['Why is the left ventricular wall thicker than the right?', 'It pumps blood around the body at higher pressure', 'It stores more oxygen', 'It receives blood directly from every vein', 'It contains no valves'],
            ['What do coronary arteries supply?', 'Oxygenated blood to heart muscle', 'Air to lung tissue', 'Digestive enzymes to the stomach', 'Urine to the bladder'],
            ['Which gas is released from blood into the alveoli?', 'Carbon dioxide', 'Oxygen only', 'Helium', 'Hydrogen'],
            ['What gas enters the blood from the alveoli?', 'Oxygen', 'Carbon dioxide only', 'Methane', 'Hydrogen'],
            ['What is a pulse?', 'Pressure wave in an artery caused by heartbeats', 'Movement of white blood cells only', 'A heart valve opening permanently', 'A blood clot'],
            ['Which feature of a red blood cell helps gas exchange?', 'Biconcave shape provides a large surface area', 'A thick rigid wall is formed', 'It develops many nuclei', 'It becomes a long muscle fibre'],
            ['What is double circulation in humans?', 'Blood passes through the heart twice in one complete circuit', 'Blood travels through the lungs twice before reaching the heart', 'The heart has two separate pulses per beat', 'Every blood vessel carries oxygenated blood'],
        ];
        $fact = $facts[($n - 1) % count($facts)];
        [$prompt, $correct] = $fact;
        $choices = array_slice($fact, 2);
        $position = ($n - 1) % 4;
        array_splice($choices, $position, 0, [$correct]);
        $options = [];
        foreach ($choices as $i => $choice) $options[] = ($i + 1).') '.$choice;
        return [$prompt.' Enter the number of the correct option. '.implode(' | ', $options), $position + 1, $correct.'.'];
    }
}
