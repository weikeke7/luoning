import { defineStore } from "pinia";

import { baseAPI } from "@/api/api.js"
import router from "../router";

export const useUserStore = defineStore("user", {
    persist: true, // 开启持久化存储
    state: () => ({
        token: null,
        userInfo: null
    }),
    actions: {
        accountLogin(formData, loading) {
            loading.value = true;

            baseAPI.post("auth/login", formData).then(res => {
                if (res.code == 200) {
                    this.token = res.result.token;

                    baseAPI.get('auth/getInfo').then((userRes) => {
                        if (userRes.code == 200) {
                            this.userInfo = userRes.result;
                            router.push("/");
                        }
                    });
                }

                loading.value = false;
            })
        },
        outLogin() {
            baseAPI.post('auth/logout').then(res => {
                this.token = null;
                this.userInfo = null;
                router.push("/login");
            })
        }
    },
});