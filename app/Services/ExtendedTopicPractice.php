<?php

namespace App\Services;

/** Additional numeric practice. Match a subject and a topic before generating a review candidate. */
final class ExtendedTopicPractice
{
    public static function rule(string $subject, string $topic, string $grade): ?string
    {
        $topic = html_entity_decode(trim($topic));
        return match ($subject) {
            'Physics' => $grade === 'Grade 9' && $topic === 'Topic 3' ? 'light' : null,
            'Biology' => $grade === 'Grade 9' && $topic === 'Reproduction' ? 'reproduction' : null,
            'Mathematics' => match ($topic) {
                'Yearly Papers Correction' => 'math_revision',
                'Matrix', 'Matrices' => 'matrix',
                'Variations' => 'proportion',
                'Functions' => 'functions',
                'Trigonometry' => 'trigonometry',
                'Similarity' => 'similarity',
                'Quadratic Formula' => 'quadratic_formula',
                'Probability' => 'probability',
                'Locus' => 'locus',
                'Statistics' => 'statistics',
                'Vector', 'Vectors' => 'vectors',
                'Kinematics' => 'straight_line_motion',
                'Circle' => 'circle_angles',
                'Transformation', 'Tranformation' => 'transforms',
                'Volumes and Total Surface Area', 'Volumes & Total Surface Area' => 'solids',
                'Area (Mensuration)' => 'areas',
                'Sequence' => 'arithmetic_progression',
                'Surds' => 'surds',
                'Polygons' => 'polygons',
                default => null,
            },
            'Pure Mathematics' => match ($topic) {
                'Integration' => 'integration',
                'Complex Number' => 'complex',
                'Differential Equations' => 'differential',
                'Iteration' => 'iteration',
                'Vectors' => 'vectors',
                'Factorisation' => 'factorisation',
                'Surds' => 'surds',
                'Nature of Roots' => 'nature_roots',
                'Long Division' => 'polynomial_division',
                'Cubic Equations' => 'cubic_equation',
                'Coordinates Geometry' => 'coordinates',
                'Trigonometry' => 'trigonometry',
                'Sine Rule and Cosine Rule' => 'sine_angle',
                default => null,
            },
            'Add Maths' => match ($topic) {
                'Yearly Papers' => 'additional_revision',
                'Integration' => 'integration',
                'Geometric Progression' => 'geometric',
                'Permutation' => 'permutation',
                'Combination' => 'combination',
                'Vector' => 'vectors',
                'Differentiation' => 'differentiation',
                'Kinematics' => 'straight_line_motion',
                default => null,
            },
            'Statistics 1' => match ($topic) {
                'Central Tendency' => 'statistics',
                'Normal Distribution' => 'normal_score',
                'Binomial Distribution' => 'binomial_mean',
                'Permutation and Combination' => 'counting',
                'Geometric Distribution' => 'waiting_time',
                'Discrete Random Variable' => 'discrete',
                default => null,
            },
            'Statistics 2' => match ($topic) {
                'Continuous Random Variables' => 'continuous',
                'Linear Combinations' => 'random_variables',
                'Sampling and Estimation' => 'sampling',
                'Hypothesis Tests' => 'test_statistic',
                default => null,
            },
            default => null,
        };
    }

    public static function question(string $rule, int $n): ?array
    {
        $a = $n + 3;
        $b = 2 + $n % 7;
        $c = $a + $b;
        $d = $a * $b;
        $double = 2 * $a;
        $square = $b * $b;
        $odd = $n % 2;
        return match ($rule) {
            'light' => $odd
                ? ["A ray makes an angle of $a degrees with a plane mirror surface. Find the angle of reflection measured from the normal in degrees.", 90 - $a, "Subtract $a from 90. Reflection and incidence angles are equal."]
                : ["An object is $a cm in front of a plane mirror. Find the distance between the object and its image in cm.", $double, "The virtual image lies $a cm behind the mirror."],
            'reproduction' => self::reproduction($n),
            'math_revision' => $odd
                ? ["Mixed revision. A price of Rs $double increases by 50%. Find the new price in rupees.", 3 * $a, "Add half the original price, Rs $a."]
                : ["Mixed revision. Solve 3x + $b = ".(3 * $a + $b).".", $a, "Subtract $b and divide by 3."],
            'additional_revision' => $odd
                ? ["Mixed revision. Find the gradient of y = {$a}x² at x = $b.", 2 * $d, "Evaluate the derivative {$double}x at $b."]
                : ["Mixed revision. Find the coefficient of x in (1 + {$b}x)^$a.", $d, "Choose the linear term once from $a factors and multiply by $b."],
            'matrix' => $odd
                ? ["Matrix A has first row ($a, $b). Matrix B has first column ($b, $c). Find the top left entry of AB.", $d + $b * $c, "Take the dot product $a × $b + $b × $c."]
                : ["The rows of a matrix are ($a, $b) and (1, $c). Find its determinant.", $a * $c - $b, "Subtract $b from $a × $c."],
            'similarity' => $odd
                ? ["Similar triangles have corresponding bases 3 cm and 6 cm. The smaller area is $a cm². Find the larger area in cm².", 4 * $a, "Multiply $a by the square of the scale factor 2."]
                : ["A model uses a scale of 1 to $a. A side measures $b cm on the model. Find its actual length in cm.", $d, "Multiply $b by $a."],
            'quadratic_formula' => ["Use the quadratic formula to find the larger root of x² − {$c}x + $d = 0.", max($a, $b), "The larger root is ($c + √({$c}² − 4 × $d))/2."],
            'probability' => $odd
                ? ["A bag holds $a red and $b green counters. One is selected at random. Find the probability of red.", "$a/$c", "Divide $a by the total of $c counters."]
                : ["A fair spinner has $a equal sectors and $b are blue. It is spun twice independently. Find the probability of blue both times.", ($b * $b).'/'.($a * $a), "Multiply $b/$a by itself."],
            'locus' => $odd
                ? ["A point stays $a cm from a fixed point. Find the diameter of its locus in cm.", $double, "The locus is a circle of radius $a cm."]
                : ["A point is equidistant from (0, 0) and ($double, 0). Find its x-coordinate.", $a, "Use the perpendicular bisector through the midpoint."],
            'statistics' => $odd
                ? ["Find the mean of $a, $c and ".($c + $b).".", $c, "The values are equally spaced around $c."]
                : ["The mean of $b observations is $a. Find their sum.", $d, "Multiply $b by $a."],
            'vectors' => $odd
                ? ["Given u = ($a, $b) and v = ($c, 1), find the first component of 2u − v.", $double - $c, "Calculate 2 × $a − $c."]
                : ["A vector starts at ($b, 1) and ends at ($c, $a). Find its horizontal component.", $a, "Subtract $b from $c."],
            'circle_angles' => $odd
                ? ["An arc subtends $double degrees at the centre. Find the angle in degrees it subtends at a point on the opposite arc.", $a, "Halve the angle at the centre."]
                : ["One angle of a cyclic quadrilateral is $a degrees. Find its opposite angle in degrees.", 180 - $a, "Opposite angles add to 180 degrees."],
            'transforms' => $odd
                ? ["Reflect ($a, $b) in the y-axis. Find the new x-coordinate.", -$a, "Reverse the sign of the x-coordinate."]
                : ["Translate ($a, $b) by the vector ($c, −1). Find the new x-coordinate.", $a + $c, "Add $c to $a."],
            'solids' => $odd
                ? ["A cuboid measures $a cm by $b cm by 3 cm. Find its volume in cm³.", 3 * $d, "Multiply $a × $b × 3."]
                : ["A cube has edge length $a cm. Find its total surface area in cm².", 6 * $a * $a, "Each of six faces has area $a × $a."],
            'polygons' => $odd
                ? ["A convex polygon has $a sides. Find its interior angle sum in degrees.", ($a - 2) * 180, "Divide the polygon into ".($a - 2)." triangles."]
                : ["The interior angles of a convex polygon total ".(($a - 2) * 180)." degrees. How many sides has it?", $a, "Divide the angle sum by 180 and add two."],
            'integration' => $odd
                ? ["Evaluate the integral of {$double}x from 0 to $b.", $a * $square, "The antiderivative is {$a}x². Evaluate at $b and 0."]
                : ["The derivative of f is {$double}x and f(0) = $b. Find f(1).", $c, "Integrate to obtain f(x) = {$a}x² + $b."],
            'geometric' => ["A geometric progression begins $a, $d. Find the third term.", $d * $b, "The common ratio is $b. Multiply $d by $b."],
            'permutation', 'combination', 'counting' => $rule === 'permutation' || ($rule === 'counting' && $odd)
                ? ["From $a people choose a captain and a different deputy. How many assignments are possible?", $a * ($a - 1), "There are $a choices followed by ".($a - 1)." choices."]
                : ["How many unordered pairs can be chosen from $a distinct objects?", intdiv($a * ($a - 1), 2), "Divide $a × ".($a - 1)." by two."],
            'complex' => ["Find the real part of ($a + {$b}i)(2 + i).", $double - $b, "Use i² = −1 to obtain 2 × $a − $b."],
            'differential' => ["Given dy/dx = {$double}x and y = $b at x = 0, find y at x = 2.", 4 * $a + $b, "Integrating gives y = {$a}x² + $b."],
            'iteration' => ["Start at $a. Each iteration doubles the previous value and adds $b. Find the value after two iterations.", 4 * $a + 3 * $b, "The first iterate is ".($double + $b).". Double it and add $b."],
            'normal_score' => ["A normal distribution has mean $a and standard deviation $b. Find the z-score of ".($a + $b * ($n % 5 + 1)).".", $n % 5 + 1, "Subtract $a from the observation and divide by $b."],
            'binomial_mean' => ["A binomial variable has $double trials and success probability 0.5. Calculate its mean.", $a, "Multiply $double by 0.5."],
            'waiting_time' => ["Independent trials have success probability 1/$a. Find the expected number of trials up to and including the first success.", $a, "The expected waiting time is the reciprocal of the success probability."],
            'discrete' => ["A random variable takes $a and $b with probabilities 1/3 and 2/3 respectively. Find its expectation.", ($a + 2 * $b).'/3', "Weight $a once and $b twice, then divide by three."],
            'continuous' => ["X is uniform on the interval from $b to ".($double + $b).". Find its expected value.", $c, "Take the midpoint of the interval."],
            'sampling' => ["A random sample of $square independent values comes from a population of standard deviation $d. Find the standard error of the sample mean.", $a, "Divide $d by the square root of $square."],
            'test_statistic' => ["Test a population mean of $a using sample mean $c, known standard deviation $square and sample size ".($square * ($n % 4 + 1) ** 2).". Find the one-sample z statistic.", $n % 4 + 1, "Divide the mean difference $b by the standard error."],
            default => null,
        };
    }

    private static function reproduction(int $n): array
    {
        $items = [
            ['Which process involves fusion of gametes?', 'Sexual reproduction', 'Budding', 'Binary fission'],
            ['Which process usually produces genetically identical offspring from one parent?', 'Asexual reproduction', 'Fertilisation', 'Pollination'],
            ['What is the male gamete in humans?', 'Sperm cell', 'Egg cell', 'Zygote'],
            ['What is the female gamete in humans?', 'Egg cell', 'Sperm cell', 'Embryo'],
            ['Where are sperm cells produced?', 'Testes', 'Prostate gland', 'Bladder'],
            ['Which organs produce egg cells in humans?', 'Ovaries', 'Oviducts', 'Kidneys'],
            ['Which tube carries sperm from the epididymis towards the urethra?', 'Sperm duct', 'Ureter', 'Oviduct'],
            ['Where does fertilisation normally occur in humans?', 'Oviduct', 'Uterus', 'Ovary'],
            ['What is formed immediately after two gametes fuse?', 'Zygote', 'Placenta', 'Foetus'],
            ['Where does a human embryo normally implant?', 'Uterine lining', 'Ovary', 'Cervix'],
            ['What is the release of an egg from an ovary called?', 'Ovulation', 'Implantation', 'Fertilisation'],
            ['Which structure connects the uterus to the vagina?', 'Cervix', 'Oviduct', 'Ovary'],
            ['Which part of a sperm cell helps it swim?', 'Tail', 'Nucleus', 'Acrosome'],
            ['Which structure holds the testes outside the abdominal cavity?', 'Scrotum', 'Urethra', 'Sperm duct'],
            ['Which type of reproduction generally produces more genetic variation?', 'Sexual reproduction', 'Budding', 'Vegetative propagation'],
            ['Which organism commonly reproduces by budding?', 'Yeast', 'Human', 'Frog'],
            ['Which is a form of asexual reproduction in plants?', 'Vegetative propagation', 'Cross-pollination', 'Fusion of gametes'],
            ['Which part of a gamete contains its chromosomes?', 'Nucleus', 'Cell membrane', 'Tail'],
            ['How many chromosomes are normally in a human sperm cell?', '23', '46', '92'],
            ['How many chromosomes are normally in a human zygote?', '46', '23', '92'],
            ['What name is given to a reproductive sex cell?', 'Gamete', 'Zygote', 'Embryo'],
            ['Which process joins the nuclei of male and female gametes?', 'Fertilisation', 'Ovulation', 'Implantation'],
            ['Which organ supports a developing human foetus?', 'Uterus', 'Ovary', 'Oviduct'],
            ['Which tube carries an egg towards the uterus?', 'Oviduct', 'Ureter', 'Urethra'],
            ['Which organ produces testosterone in the male reproductive system?', 'Testis', 'Bladder', 'Prostate gland'],
            ['Which organ releases oestrogen during the menstrual cycle?', 'Ovary', 'Cervix', 'Oviduct'],
            ['What is the shedding of the uterine lining called?', 'Menstruation', 'Ovulation', 'Implantation'],
            ['What is the main function of a sperm cell?', 'Deliver paternal genetic material', 'Support an embryo', 'Produce eggs'],
            ['Which cell normally contains more cytoplasm?', 'Human egg cell', 'Human sperm cell', 'Both have equal amounts'],
            ['Which process produces gametes in humans?', 'Meiosis', 'Binary fission', 'Budding'],
        ];
        [$stem, $correct, $b, $c] = $items[($n - 1) % count($items)];
        $options = [$b, $c];
        $position = ($n * 7 + intdiv($n, 4)) % 3;
        array_splice($options, $position, 0, [$correct]);
        return ["$stem Enter the correct option number. 1. $options[0] 2. $options[1] 3. $options[2]", $position + 1, "$correct."];
    }
}
