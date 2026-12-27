import { useLocalSearchParams } from 'expo-router';
import { SignInScreen } from '../features/sign-in/SignInScreen';

export default function SignIn() {
    const { refused } = useLocalSearchParams<{ refused?: string }>();

    return <SignInScreen refused={refused !== undefined} />;
}
