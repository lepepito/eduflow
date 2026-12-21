/** Formes des données envoyées par les contrôleurs. */

export type CourseCard = {
    slug: string;
    title: string;
    code: string;
    cover: string;
    subject: string | null;
    summary: string | null;
    hours: number;
    price_cents: number;
    owner: string | null;
    institution: string | null;
};

export type EnrollmentCard = {
    course: CourseCard;
    status: 'active' | 'waitlisted' | 'completed' | 'cancelled';
    waitlist_position: number | null;
    percent: number;
    last_activity_at: string | null;
    completed_at: string | null;
    ends_at: string | null;
};

/** Arbre d'une règle de déblocage, avec ce qui est déjà rempli. */
export type RuleNode = {
    type:
        | 'all'
        | 'any'
        | 'not'
        | 'lesson_completed'
        | 'score_at_least'
        | 'date_reached';
    satisfied: boolean;
    label?: string;
    min?: number;
    score?: number | null;
    date?: string;
    children?: RuleNode[];
};

export type LessonType = 'text' | 'video' | 'document' | 'quiz';

export type OutlineLesson = {
    key: string;
    title: string;
    type: LessonType;
    duration_min: number;
    is_required: boolean;
    completed: boolean;
    started: boolean;
    unlocked: boolean;
    lock: RuleNode | null;
};

export type OutlineModule = {
    key: string;
    title: string;
    lessons: OutlineLesson[];
};

export type EvaluationState =
    | 'in_progress'
    | 'locked'
    | 'upcoming'
    | 'open'
    | 'awaiting'
    | 'graded'
    | 'missed';

export type EvaluationSummary = {
    id: number;
    title: string;
    kind: 'quiz' | 'assignment' | 'exam';
    kind_label: string;
    course: { title: string; slug: string; cover: string };
    opens_at: string | null;
    closes_at: string | null;
    duration_min: number | null;
    questions: number;
    secure_mode: boolean;
};

export type LearnerEvaluation = EvaluationSummary & {
    state: EvaluationState;
    attempts: number;
    max_attempts: number | null;
    last_attempt_id: number | null;
    score: number | null;
};

export type QuestionKind =
    | 'single'
    | 'multiple'
    | 'true_false'
    | 'cloze'
    | 'matching'
    | 'open'
    | 'code'
    | 'file';

export type Choice = { id: string; text: string };

export type Question = {
    id: number;
    position: number;
    type: QuestionKind;
    type_label: string;
    points: number;
    statement: string;
    options: {
        choices?: Choice[];
        left?: Choice[];
        right?: Choice[];
        blanks?: string[];
        language?: string;
        starter?: string;
        accept?: string;
    } | null;
};

/** Réponse d'un candidat, selon le type de question. */
export type AnswerValue = {
    choice?: string;
    choices?: string[];
    value?: boolean;
    blanks?: Record<string, string>;
    pairs?: Record<string, string>;
    text?: string;
    code?: string;
    media_id?: number;
    name?: string;
} | null;

export type GradedQuestion = Question & {
    answer: AnswerValue;
    solution: {
        choice?: string;
        choices?: string[];
        value?: boolean;
        blanks?: Record<string, string[]>;
        pairs?: Record<string, string>;
    } | null;
    explanation: string | null;
    rubric: { label: string; points: number }[] | null;
    score: number | null;
    comments: string[];
};

export type GradingItem = {
    id: number;
    title: string;
    double_marking: boolean;
    course: { title: string; cover: string };
    first: number;
    second: number;
    arbitration: number;
    total: number;
};

export type EvaluationStats = {
    count: number;
    submitted: number;
    mean: number;
    median: number;
    deviation: number;
    pass_rate: number;
    distribution: number[];
    items: {
        question_id: number;
        count: number;
        difficulty: number;
        discrimination: number | null;
        theme: string | null;
        statement: string | null;
        type: string | null;
    }[];
    analyzed_at: string;
};

export type SimilarityFlag = {
    id: number;
    method: string;
    score: number;
    details: { shared?: number } | null;
    status: string;
    copies: [string, string];
};

export type RoomSummary = {
    id: number;
    name: string;
    capacity: number;
    evaluation: {
        title: string;
        opens_at: string | null;
        closes_at: string | null;
        duration_min: number | null;
    };
    course: { title: string; cover: string };
    window: 'upcoming' | 'open' | 'closed';
    started: number;
    open: number;
    incidents: number;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
