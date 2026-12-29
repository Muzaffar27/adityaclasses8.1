<?php

namespace App\Services;

/** Reviewed factual answers to complete, diagram-free science questions. */
class VerifiedChoiceAnswerRules
{
    private const ANSWERS = [
        'Which of the following shows the correct sequence of blood flow through blood vessels?' => 'Artery → Capillary → Vein',
        'Which blood vessel has a wall that is only one cell thick?' => 'Capillary',
        'What is the main function of lymphocytes?' => 'Producing antibodies',
        'Which component of blood is a pale yellow liquid?' => 'Plasma',
        'A blockage in a coronary artery may directly lead to' => 'a heart attack',
        'Why do arteries have thick muscular and elastic walls?' => 'To withstand high blood pressure',
        'Why do mature human red blood cells lack a nucleus?' => 'To provide more space for haemoglobin',
        'Which feature allows substances to diffuse rapidly between the blood and body cells?' => 'Thin capillary walls',
        'Which statement correctly describes the pulse rate of a healthy person after exercise?' => 'It gradually returns to its resting value',
        'What causes a pulse to be produced?' => 'Rhythmic stretching and recoiling of artery walls',
        'Which substance gives red blood cells their red colour?' => 'Haemoglobin',
        'Where is the heart located in the human body?' => 'In the chest, slightly to the left of the centre',
        'What is the main function of the heart?' => 'To pump blood around the body',
        'Hypertension is a condition in which' => 'the blood pressure is persistently too high',
        'Which of the following increases the risk of hypertension?' => 'Excessive salt consumption',
        'Which of the following describes the shape of a red blood cell?' => 'Biconcave disc',
        'Which of the following lists the three main components of the blood circulatory system?' => 'Heart, blood and blood vessels',
        'The human heart is approximately the size of' => 'a clenched fist',
        'What may happen when fatty deposits accumulate inside an artery?' => 'Blood flow becomes restricted',
        'A student counts 18 pulses in 15 seconds. What is the student’s pulse rate?' => '72 beats per minute',
        "Which instrument is most suitable for measuring the time taken to count a person's pulse?" => 'Stopwatch',
        'Which type of white blood cell engulfs and digests harmful microorganisms?' => 'Phagocyte',
        'What is fertilisation?' => 'The fusion of the nuclei of male and female gametes',
        'Which structure carries both urine and semen out of the male body at different times?' => 'Urethra',
        'What is implantation?' => 'The attachment of an early embryo to the lining of the uterus',
        'Which two cells are involved in fertilisation in humans?' => 'Sperm and ovum',
        'Which structure separates the uterus from the vagina?' => 'Cervix',
        'How does yeast reproduce asexually?' => 'By forming buds',
        'Which virus is responsible for causing AIDS?' => 'HIV',
        'What is reproduction?' => 'Production of new individuals of the same species',
        'Which organ produces female gametes?' => 'Ovary',
        'What happens immediately after a zygote is formed and begins to develop?' => 'It undergoes repeated cell division',
        'In which structure does fertilisation normally occur?' => 'Oviduct',
        'What does the abbreviation STD stand for?' => 'Sexually Transmitted Disease',
        'Which statement about asexual reproduction is correct?' => 'Offspring are genetically identical to the parent',
        'Which system of the human body is mainly attacked by HIV?' => 'Immune system',
        'What is the main function of the sperm duct?' => 'To transport sperm towards the urethra',
        'Which organ is responsible for the production of sperm cells?' => 'Testis',
        'Which organ allows the foetus to grow and develop?' => 'Uterus',
        'Which structure holds the testes outside the body?' => 'Scrotum',
        'Which of the following organisms reproduces asexually by dividing into two new individuals?' => 'Amoeba',
        'Which structure acts as the birth canal?' => 'Vagina',
        'Which of the following activities does NOT transmit HIV?' => 'Shaking hands with a person living with HIV',
        'Which substance consists of sperm cells mixed with fluids produced by glands?' => 'Semen',
        'Which structure enables a sperm cell to swim towards an egg?' => 'Tail',
        'Which structure enables a strawberry plant to reproduce asexually?' => 'Runner',
        'Which of the following is a sexually transmitted disease?' => 'Syphilis',
    ];

    public function suggest(array $content): ?array
    {
        if (!empty($content['diagrams']) || !empty($content['math']) || !empty($content['instructions'])) return null;
        $text = trim($content['text'] ?? '');
        $lines = preg_split('/\R/u', $text);
        if (count($lines) !== 5) return null;
        $answer = self::ANSWERS[trim(array_shift($lines))] ?? null;
        if ($answer === null) return null;
        $choices = [];
        foreach ($lines as $index => $line) {
            $label = chr(65 + $index);
            if (!preg_match('/^'.$label.'\.\s+(.+)$/D', trim($line), $match)) return null;
            $choices[$label] = self::normalize($match[1]);
        }
        $matches = array_keys($choices, self::normalize($answer), true);
        if (count($matches) !== 1 || count(array_unique($choices)) !== 4) return null;
        $final = $matches[0].'. '.$answer;
        return ['supported' => true, 'generator' => 'reviewed-science-choice-v1', 'answer' => [
            'final_answer' => $final, 'accepted_answers' => [$final], 'working' => [$answer.'.'], 'marks' => null,
            'marking_method' => 'exact_symbolic', 'answer_form' => 'multiple_choice', 'unit' => null, 'rubric' => [],
        ]];
    }

    public static function compare(string $response, string $expected): ?bool
    {
        if (!preg_match('/^([A-D])\.\s+(.+)$/D', $expected, $target)) return null;
        $response = trim($response);
        if (preg_match('/^([A-D])(?:[.)])?$/iD', $response, $label)) return strtoupper($label[1]) === $target[1];
        if (preg_match('/^([A-D])[.)]\s+(.+)$/iD', $response, $label)) {
            return strtoupper($label[1]) === $target[1] && self::normalize($label[2]) === self::normalize($target[2]);
        }
        return self::normalize($response) === self::normalize($target[2]);
    }

    private static function normalize(string $text): string
    {
        return preg_replace('/^the\s+/u', '', mb_strtolower(rtrim(trim(preg_replace('/\s+/u', ' ', $text)), '.')));
    }
}
