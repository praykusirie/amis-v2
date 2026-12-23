import { CommentsPage } from '@/components/assessment/comments-page';
import { type CommentPageProps } from '@/types/assessment';

export default function SubjectComments(props: CommentPageProps) {
    return <CommentsPage kind="subject" props={props} />;
}
