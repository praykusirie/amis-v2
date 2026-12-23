import { CommentsPage } from '@/components/assessment/comments-page';
import { type CommentPageProps } from '@/types/assessment';

export default function ClassComments(props: CommentPageProps) {
    return <CommentsPage kind="class" props={props} />;
}
